{{-- Cancel form of one promotion in the ad's side column. Needs $promotion (AdPromotion). --}}
@php
    $isActive = $promotion->status === \App\Enums\PromotionStatus::ACTIVE;
    $refunds = app(\App\Services\Promotions\PromotionRefundCalculator::class);
    $proRata = $isActive ? $refunds->amount($promotion, \App\Enums\PromotionRefundMode::PRO_RATA) : null;
    $fullRefund = $isActive ? $refunds->amount($promotion, \App\Enums\PromotionRefundMode::FULL) : null;
@endphp
<form method="POST" action="{{ route('admin.finance.promotions.cancel', $promotion) }}" data-confirm="{{ $isActive ? 'إلغاء الترويج؟ سيُضاف إلى محفظة البائع المبلغ الظاهر على الزر الذي تضغطه.' : 'إلغاء الترويج؟ لم يُدفع شيء بعد، فلا يوجد مبلغ يُعاد.' }}" class="grid gap-2 pt-1">
    @csrf
    <x-admin.input name="reason" :id="'cancel-' . $promotion->id" label="سبب الإلغاء (يظهر للبائع)" label-hidden placeholder="سبب الإلغاء (مطلوب)" maxlength="500" required class="min-w-40" />
    @if ($isActive)
        <input type="hidden" name="quoted_pro_rata" value="{{ $proRata }}">
        <input type="hidden" name="quoted_full" value="{{ $fullRefund }}">
        <p class="text-ink-500">الافتراضي: استرداد بنسبة المدة المتبقية. الاسترداد الكامل لأخطائنا نحن، ويحتاج السبب أعلاه.</p>
        <div class="flex flex-wrap items-center gap-2">
            <x-admin.button variant="danger" size="sm" icon="x-circle" name="refund_mode" value="pro_rata">إلغاء واسترداد <span dir="ltr">{{ $proRata }} {{ $promotion->currency }}</span> (بنسبة المتبقي)</x-admin.button>
            <x-admin.button variant="danger-ghost" size="sm" icon="x-circle" name="refund_mode" value="full">إلغاء واسترداد كامل <span dir="ltr">{{ $fullRefund }} {{ $promotion->currency }}</span></x-admin.button>
        </div>
    @else
        <div><x-admin.button variant="danger" size="sm" icon="x-circle">إلغاء</x-admin.button></div>
    @endif
</form>
