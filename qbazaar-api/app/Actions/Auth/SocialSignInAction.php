<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialProvider;
use App\Exceptions\DomainException;
use App\Exceptions\ErrorCode;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\AccountFinder;
use App\Services\Auth\DeviceContext;
use App\Services\Auth\SignInResult;
use App\Services\Auth\Social\SocialCredential;
use App\Services\Auth\Social\SocialIdentity;
use App\Services\Auth\Social\SocialIdentityResolver;
use App\Services\Auth\Social\SocialSignUpTicket;
use App\Support\IdentifierNormalizer;

/**
 * Google / Apple / Facebook sign-in. The provider subject is matched
 * first; otherwise the provider-verified email links the existing account.
 * A new person signs up with the same details as the email-code flow, and
 * their phone stays unverified until they prove it by SMS. A new person who
 * has not sent their details yet gets a single-use ticket for the verified
 * identity, so the completing call never re-sends a one-time code or token.
 */
class SocialSignInAction
{
    public function __construct(
        private readonly SocialIdentityResolver $resolver,
        private readonly SocialSignUpTicket $tickets,
        private readonly AccountFinder $accounts,
        private readonly RegisterUserAction $registerUser,
        private readonly CompleteSignInAction $completeSignIn,
        private readonly ConfirmEmailOwnershipAction $confirmEmailOwnership,
    ) {}

    /**
     * @param array{full_name: string, phone: string, account_type: string, language?: string}|null $registration
     *
     * @throws DomainException
     */
    public function execute(SocialProvider $provider, SocialCredential $credential, ?array $registration, DeviceContext $device): SignInResult
    {
        $identity = $this->resolver->resolve($provider, $credential);
        $result = $this->signIn($provider, $identity, $registration, $device);

        if ($identity->ticketId !== null) {
            $this->tickets->consume($identity->ticketId);
        }

        return $result;
    }

    /**
     * @param array{full_name: string, phone: string, account_type: string, language?: string}|null $registration
     *
     * @throws DomainException
     */
    private function signIn(SocialProvider $provider, SocialIdentity $identity, ?array $registration, DeviceContext $device): SignInResult
    {
        /** @var SocialAccount|null $account */
        $account = SocialAccount::query()
            ->with('user')
            ->where('provider', $provider)
            ->where('provider_user_id', $identity->subject)
            ->first();

        /** @var User|null $user */
        $user = $account->user ?? $this->accounts->byEmail($identity->email);

        if ($user === null) {
            return $this->signUp($identity, $registration, $device);
        }

        if ($account === null) {
            $this->link($user, $identity);
        }

        $takenOver = IdentifierNormalizer::normalize($user->email) === IdentifierNormalizer::normalize($identity->email)
            && $this->confirmEmailOwnership->execute($user);

        return $this->completeSignIn->execute($user, $device, $takenOver);
    }

    /**
     * @param array{full_name: string, phone: string, account_type: string, language?: string}|null $registration
     *
     * @throws DomainException
     */
    private function signUp(SocialIdentity $identity, ?array $registration, DeviceContext $device): SignInResult
    {
        if ($registration === null) {
            throw new DomainException(ErrorCode::AUTH_REGISTRATION_REQUIRED, details: [
                'email' => $identity->email,
                'full_name' => $identity->name,
                'ticket' => $this->tickets->issue($identity),
            ]);
        }

        $created = $this->registerUser->execute([...$registration, 'email' => $identity->email], $device, emailVerified: true);

        $this->link($created['user'], $identity);

        return SignInResult::registered($created['user'], $created['tokens']);
    }

    private function link(User $user, SocialIdentity $identity): void
    {
        SocialAccount::query()->firstOrCreate(
            ['provider' => $identity->provider, 'provider_user_id' => $identity->subject],
            ['user_id' => $user->id, 'email' => $identity->email],
        );
    }
}
