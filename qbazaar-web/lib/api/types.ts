/**
 * Shared TypeScript types mirroring qbazaar-contracts/openapi/v1.yaml.
 *
 * These shapes are 1:1 with the OpenAPI schemas and should change ONLY when
 * the contract changes. The Prism mock and the eventual Laravel backend both
 * promise these envelopes.
 */

// ── Auth domain ─────────────────────────────────────────────────────────────
export type AccountType = 'private' | 'business';

export type UserStatus =
  | 'active'
  | 'suspended'
  | 'deactivated'
  | 'pending_deletion';

export type Language = 'ar' | 'en';

export interface User {
  id: string;
  full_name: string;
  email: string;
  phone: string;
  account_type: AccountType;
  status: UserStatus;
  email_verified: boolean;
  phone_verified: boolean;
  language: Language;
  avatar_url: string | null;
  avatar_thumb_url?: string | null;
  avatar_medium_url?: string | null;
  created_at: string;
}

export interface Token {
  access_token: string;
  refresh_token: string;
  token_type: 'Bearer';
  expires_in: number;
}

// ── Request bodies ──────────────────────────────────────────────────────────
export interface RegisterRequest {
  full_name: string;
  email: string;
  phone: string;
  password: string;
  account_type: AccountType;
  language?: Language;
  accepted_terms: true;
}

export interface LoginRequest {
  identifier: string;
  password: string;
}

export interface RefreshRequest {
  refresh_token: string;
}

// ── Envelopes ──────────────────────────────────────────────────────────────
export interface SuccessEnvelope<T> {
  success: true;
  data: T;
}

export interface ApiError {
  code: string;
  message_key: string;
  message: string;
  details?: Record<string, string[]> | null;
  request_id?: string;
}

export interface ErrorEnvelope {
  success: false;
  error: ApiError;
}

export type AuthResponseData = {
  user: User;
  tokens: Token;
};

export type AuthResponseEnvelope = SuccessEnvelope<AuthResponseData>;

// ── OTP / password-reset / email-verification (Wave 2) ─────────────────────
export interface OtpSendRequest {
  phone: string;
}

export interface OtpVerifyRequest {
  phone: string;
  code: string;
}

export interface OtpSendResponseData {
  sent_to: string;
  expires_in: number;
  can_resend_in: number;
}

export type OtpSendResponseEnvelope = SuccessEnvelope<OtpSendResponseData>;

export interface OtpVerifyResponseData {
  phone_verified: true;
}

export interface ForgotPasswordRequest {
  email: string;
}

export interface ResetPasswordRequest {
  email: string;
  token: string;
  password: string;
  password_confirmation: string;
}

export interface VerifyEmailQuery {
  signature?: string;
  expires?: string;
}

// Stable list of error codes the UI switches on (see error-codes.md).
export const AuthErrorCode = {
  InvalidCredentials: 'AUTH_001',
  AccountSuspended: 'AUTH_002',
  PhoneNotVerified: 'AUTH_003',
  OtpExpired: 'AUTH_004',
  OtpInvalid: 'AUTH_005',
  AuthRateLimited: 'AUTH_006',
  EmailExists: 'AUTH_007',
  PhoneExists: 'AUTH_008',
  TokenExpired: 'AUTH_009',
  TokenInvalid: 'AUTH_010',
  RegistrationRequired: 'AUTH_011',
  DeviceChallengeInvalid: 'AUTH_012',
  SocialTokenInvalid: 'AUTH_013',
  SocialProviderUnavailable: 'AUTH_015',
  SocialEmailMissing: 'AUTH_016',
  DeviceSmsUnavailable: 'AUTH_017',
  DeviceNoChannel: 'AUTH_018',
  ValidationFailed: 'VALIDATION_FAILED',
  RateLimited: 'RATE_LIMIT_EXCEEDED',
  TurnstileFailed: 'TURNSTILE_001',
} as const;

export type AuthErrorCodeValue =
  (typeof AuthErrorCode)[keyof typeof AuthErrorCode];

// ── Account / Users domain (Sprint 2) ──────────────────────────────────────
// Shapes are aligned with the upcoming OpenAPI schemas — the backend agent
// will land the contract update in this same wave.

/**
 * Counters surfaced on the authenticated account dashboard.
 * Backend: `GET /account/summary` (contract schema `AccountSummary`).
 */
export interface AccountSummary {
  /** Every listing that has left the draft stage. */
  my_ads: number;
  drafts: number;
  ads_by_status: Record<AdStatus, number>;
  conversations: number;
  unread_messages: number;
  unread_notifications: number;
  favorites: number;
  saved_searches: number;
}

/**
 * The full editable profile for the currently signed-in user.
 * Backend: `GET /account/profile`.
 */
export interface AccountProfile extends User {
  bio: string | null;
  /**
   * False for accounts made with an emailed or texted code: they confirm a
   * password change or a deletion with the code of `POST /account/reauth-code`.
   * Optional because a user object from a sign-in answer leaves it out.
   */
  has_password?: boolean;
}

export interface UpdateProfileRequest {
  full_name: string;
  language: Language;
  bio?: string | null;
}

/**
 * How the user proves it is them before a password change, a deactivation or
 * a deletion: exactly one of their password or the emailed step-up code. The API refuses
 * both together, and a password from an account that has none.
 */
export type AccountProof =
  | { password: string; reauth_code?: never }
  | { reauth_code: string; password?: never };

export interface ChangePasswordRequest {
  proof: AccountProof;
  new_password: string;
  password_confirmation: string;
}

/**
 * Privacy toggles persisted in a JSON column on `users`.
 * Backend: `GET, PUT /account/privacy-settings`.
 */
export interface PrivacySettings {
  show_phone: boolean;
  show_email: boolean;
  allow_chat: boolean;
  indexed_by_search: boolean;
}

export interface VerificationStatus {
  email_verified: boolean;
  phone_verified: boolean;
  business_verified: boolean;
  kyc_verified: boolean;
}

/**
 * One row in the active-sessions list.
 * Backend: `GET /account/sessions`.
 */
export interface UserSession {
  id: string;
  device_label: string | null;
  ip_address: string | null;
  user_agent: string | null;
  last_used_at: string;
  created_at: string;
  is_current: boolean;
}

/** `POST /account/reauth-code`: the step-up code asked before an email or phone change. */
export interface ReauthCodeResponse {
  expires_in: number;
  can_resend_in: number;
}

/** `POST /account/email` and `POST /account/phone`. */
export type ContactChangeRequest<K extends 'email' | 'phone'> = Record<K, string> & { reauth_code: string };

/** The email switch of each notification topic (`/account/email-preferences`). */
export interface EmailPreferences {
  user_messages: boolean;
  offers: boolean;
  listing_updates: boolean;
  saved_search_alerts: boolean;
  newsletters: boolean;
}

/** Body of `POST /account/addresses` (and, partly, `PATCH /account/addresses/{id}`). */
export interface SavedAddressInput {
  full_name: string;
  street: string;
  house_number: string;
  supplement?: string | null;
  postal_code?: string | null;
  city: string;
  is_default?: boolean;
}

export interface BlockedUser {
  id: string;
  full_name: string;
  avatar_url: string | null;
  blocked_at: string;
}

export type Weekday = 'sat' | 'sun' | 'mon' | 'tue' | 'wed' | 'thu' | 'fri';

export interface OpeningHours {
  day: Weekday;
  closed: boolean;
  /** "09:00"; null when `closed`. */
  open: string | null;
  /** May be earlier than `open` for hours past midnight. */
  close: string | null;
}

/**
 * Business details of a business account. In the public view the contact
 * phone and email are null unless the owner's privacy settings show them.
 */
export interface BusinessProfile {
  business_name: string | null;
  about: string | null;
  legal_name: string | null;
  commercial_registration_number: string | null;
  contact_phone: string | null;
  contact_email: string | null;
  website: string | null;
  address: string | null;
  opening_hours: OpeningHours[];
  cover_url: string | null;
  updated_at: string | null;
}

/** `GET /users/{id}/public-profile`. */
export interface PublicUserProfile extends PublicUser {
  /** Whether the caller follows this user; false for guests and for yourself. */
  is_following: boolean;
  /** Null for private accounts. */
  business_profile: BusinessProfile | null;
}

/** Response of `POST` / `DELETE /users/{id}/follow`. */
export interface FollowState {
  following: boolean;
  user_id: string;
  followers_count: number;
}

/** A business account in the `GET /companies` directory (most followed first). */
export interface Company {
  id: string;
  /** The business profile name, or the account name when none is set. */
  business_name: string;
  /** First 160 characters of the business description. */
  about: string | null;
  avatar_url: string | null;
  cover_url: string | null;
  followers_count: number;
  active_ads_count: number;
  rating_avg: number;
  rating_count: number;
  is_following: boolean;
  joined_at: string;
}

/** A buyer's review of a seller. */
export interface Review {
  id: string;
  rating: number;
  comment: string | null;
  created_at: string;
  reviewer?: { id: string; full_name: string; avatar_url: string | null };
  ad?: { id: string; title: string };
}

export interface CreateReviewRequest {
  rating: number;
  comment?: string | null;
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface PaginatedEnvelope<T> {
  success: true;
  data: T[];
  meta: PaginationMeta;
}

export const UserErrorCode = {
  UserNotFound: 'USER_001',
  BlockAdminForbidden: 'USER_002',
  BlockSelfForbidden: 'USER_003',
  /** Blocked either way between the two users. */
  BlockedBetweenUsers: 'USER_006',
  /** Wrong current password on `PUT /account/password`. */
  PasswordCurrentRequired: 'USER_004',
  /**
   * Wrong password on `POST /account/deactivate` and
   * `DELETE /account/delete-request` (the API names it
   * USER_DEACTIVATION_PASSWORD_REQUIRED and uses it for both).
   */
  DeactivationPasswordRequired: 'USER_005',
} as const;

export type UserErrorCodeValue =
  (typeof UserErrorCode)[keyof typeof UserErrorCode];

// ── Account lifecycle / Avatar (Sprint 2 Wave 2) ───────────────────────────

/**
 * Response from `POST /account/data-export-request`.
 * The actual export file is delivered out-of-band via email — the API only
 * confirms the job has been queued.
 */
export interface DataExportResponse {
  status: 'queued' | 'processing' | 'ready';
  requested_at: string;
  estimated_ready_in_minutes?: number | null;
}

export interface DeactivateAccountRequest {
  proof: AccountProof;
  reason?: string | null;
}

export interface DeleteAccountRequest {
  proof: AccountProof;
  reason?: string | null;
}

/**
 * Response from `POST /uploads/avatar`. The backend returns three URLs:
 *
 * - `avatar_url`        full-resolution image (cropped 1:1 by the client)
 * - `avatar_thumb_url`  ~64px thumbnail used in lists + sidebar
 * - `avatar_medium_url` ~256px medium used on profile cards
 */
export interface AvatarUploadResponse {
  avatar_url: string;
  avatar_thumb_url: string;
  avatar_medium_url: string;
}

// ── Reference data (Sprint 3) ──────────────────────────────────────────────
// Categories + locations are read-only public data loaded once and cached
// aggressively (the contract advertises 1h/24h cache headers). The shapes
// below mirror `qbazaar-contracts/openapi/v1.yaml` for Sprint 3.

/**
 * Bilingual string used everywhere reference data needs both Arabic and
 * English labels (categories, filters, fields, locations).
 */
export type LocalizedString = { ar: string; en: string };

/**
 * One row of `categories`. `custom_fields` and `custom_filters` are surfaced
 * inline on the category detail/listing pages — they're nullable because the
 * leaf-vs-parent distinction is enforced by the backend, not the schema.
 */
export interface Category {
  id: string;
  parent_id: string | null;
  slug: string;
  name: LocalizedString;
  description: LocalizedString | null;
  /** Lucide-react icon name, e.g. 'Car', 'Home', 'Smartphone'. */
  icon: string | null;
  order: number;
  is_active: boolean;
  custom_fields: CategoryField[] | null;
  custom_filters: CategoryFilter[] | null;
  /** Cached count surfaced by the API; zero until Sprint 5 ships ads. */
  ads_count: number;
  /** Of `ads_count`, the ads published since local midnight (Asia/Qatar). */
  today_count: number;
  created_at: string;
  updated_at: string;
}

/**
 * A category plus its nested children — the shape returned by
 * `GET /api/v1/categories/tree`. Used for the explorer + breadcrumb.
 */
export interface CategoryNode extends Category {
  children: CategoryNode[];
}

export type CategoryFilterType = 'select' | 'range' | 'boolean';

export interface CategoryFilter {
  key: string;
  label: LocalizedString;
  type: CategoryFilterType;
  options: string[] | null;
}

export type CategoryFieldType =
  | 'text'
  | 'number'
  | 'select'
  | 'boolean'
  | 'date';

export interface CategoryField {
  key: string;
  label: LocalizedString;
  type: CategoryFieldType;
  required: boolean;
  /** Raw option values, as stored on ads and matched by search filters. */
  options: string[] | null;
  /** The same options with their label in the request language; send the `value`, show the `label`. */
  options_labeled?: CategoryFieldOption[] | null;
  /** Whether the field's value is one of the listing-card chips (`AdSummary.spec_chips`). */
  show_in_card?: boolean;
}

export interface CategoryFieldOption {
  value: string;
  label: string;
}

export interface CategoryStats {
  ads_count: number;
  sub_ads_count: number;
  today_count: number;
}

/** One child category of a category page with its newest ads (up to 6). */
export interface CategorySection {
  category: Category;
  ads: AdSummary[];
}

/** `GET /api/v1/categories/{slug}`: one section per active child, in display order. */
export interface CategoryPage {
  category: Category;
  parent: Category | null;
  sub_category_count: number;
  sections: CategorySection[];
  /** Whether the caller favourited this category; false for guests. */
  is_favorited: boolean;
}

/** One row of `GET /account/favorite-categories`. */
export interface FavoriteCategory {
  id: string;
  slug: string;
  name: LocalizedString;
  icon: string | null;
  favorited_at: string;
}

/** The state `PUT` / `DELETE /account/favorite-categories/{slug}` answers with. */
export interface FavoriteCategoryState {
  favorited: boolean;
}

export type LocationType = 'city' | 'district' | 'area';

/**
 * One node in the Qatar location tree. Children are inlined so the whole
 * tree fits in a single payload (it's small + extremely cacheable).
 */
export interface Location {
  id: string;
  parent_id: string | null;
  slug: string;
  name: LocalizedString;
  type: LocationType;
  lat: number | null;
  lng: number | null;
  children: Location[];
}

export type ReferenceErrorCode = 'CATEGORY_NOT_FOUND' | 'LOCATION_NOT_FOUND';

// ── Ads / Media (Sprint 4 + 5) ─────────────────────────────────────────────
// Wave A covers the public listing surface plus owner CRUD. Search, favourites
// and messaging hooks are deliberately deferred to later sprints — these
// shapes mirror `qbazaar-contracts/openapi/v1.yaml` (BE-4.x / BE-5.x).

export type PriceType = 'fixed' | 'negotiable' | 'free' | 'contact';
export type AdCondition = 'new' | 'like_new' | 'used';
/** `offering` sells an item, `wanted` looks for one ("Looking for"). */
export type AdType = 'offering' | 'wanted';
export type AdShipping = 'pickup_only' | 'delivery';
/** Seller account type: a person or a business ("Dealer" in the design). */
export type SellerType = 'private' | 'business';
export type AdStatus =
  | 'draft'
  | 'pending'
  | 'active'
  | 'sold'
  | 'expired'
  | 'rejected'
  | 'blocked';

/** What a buyer is told about a saved or chatted-about ad (contract `AdAvailability`). */
export type AdAvailability = 'available' | 'sold' | 'unavailable';

/** Owner only: the preset reason staff gave when they rejected or suspended the ad. */
export interface AdStatusReason {
  code: string;
  label: string;
}

/**
 * The three responsive variants the backend pre-renders for every uploaded
 * ad image, plus the canonical WebP fallback. URLs are absolute.
 */
export interface MediaSizes {
  thumbnail: string;
  medium: string;
  large: string;
  original_webp: string;
}

/**
 * WebP copies of `thumbnail`, `medium` and `large`: the same box, about 40%
 * lighter. Each is null until the API has rendered it; the JPEG in `sizes`
 * is the photo to show then.
 */
export interface MediaWebpSizes {
  thumbnail: string | null;
  medium: string | null;
  large: string | null;
}

/**
 * One image (or attachment) tied to an ad. `blurhash` is the compact preview
 * the UI decodes client-side while the full image loads. `order` is the
 * gallery sort key and is mutated by the reorder endpoint.
 */
export interface Media {
  id: string;
  collection: string;
  url: string;
  sizes: MediaSizes;
  /** Absent from API builds older than the WebP copies. */
  webp?: MediaWebpSizes;
  blurhash: string | null;
  width: number | null;
  height: number | null;
  order: number;
  size_bytes: number;
}

export interface VerificationBadges {
  email_verified: boolean;
  phone_verified: boolean;
  business_verified: boolean;
}

/**
 * Public user card: embedded on the ad detail payload (`ad.user`) and the base
 * of `PublicUserProfile`. `phone` and `email` are present only when the user's
 * privacy settings show them.
 */
export interface PublicUser {
  id: string;
  full_name: string;
  avatar_url: string | null;
  account_type: AccountType;
  /** Set for business accounts only. */
  business_name: string | null;
  joined_at: string;
  verification_badges: VerificationBadges;
  /** Stored count of the user's active ads. */
  ads_count: number;
  rating_avg: number;
  rating_count: number;
  followers_count: number;
  following_count: number;
  phone?: string;
  email?: string;
}

export interface Ad {
  id: string;
  user_id: string;
  category_id: string;
  location_id: string;
  latitude: number | null;
  longitude: number | null;
  title: string;
  description: string;
  price: number | null;
  price_type: PriceType;
  currency: 'QAR';
  condition: AdCondition | null;
  ad_type: AdType;
  shipping: AdShipping;
  /** Delivery fee as an exact decimal ("15.00"); null is free delivery. */
  shipping_fee: string | null;
  quantity: number;
  postal_code: string | null;
  /** Null for other viewers unless `show_full_address`; the seller always sees it. */
  street: string | null;
  show_full_address: boolean;
  status: AdStatus;
  /** Set for the owner of a rejected or suspended ad; null otherwise. */
  status_reason?: AdStatusReason | null;
  /** Free-form bag keyed by `CategoryField.key` — values arrive verbatim. */
  custom_fields: Record<string, unknown>;
  views_count: number;
  favorites_count: number;
  /** Whether the signed-in caller saved the ad; false for guests. */
  is_favorited?: boolean;
  published_at: string | null;
  expires_at: string | null;
  created_at: string;
  updated_at: string;

  // Included on `GET /ads/{id}` and `POST/PUT` responses.
  user?: PublicUser;
  category?: Category;
  location?: Location;
  /** Ordered by `order` asc — UI should not re-sort. */
  images?: Media[];
}

/** Paid promotion of an ad (contract `PromotionType`), weakest first. */
export type PromotionType = 'highlight' | 'push_up' | 'gallery' | 'premium';

/**
 * Trimmed shape returned by the public list endpoint — keeps payloads small
 * for the home feed. The full ad is fetched on the detail page.
 */
export interface AdSummary {
  id: string;
  title: string;
  /** The description as one plain-text line of at most about 120 characters. */
  summary?: string;
  price: number | null;
  price_type: PriceType;
  currency: 'QAR';
  status: AdStatus;
  /** Set on the owner's own list for a rejected or suspended ad; null otherwise. */
  status_reason?: AdStatusReason | null;
  /** Sold or no longer available, for saved ads and chats. */
  availability?: AdAvailability;
  available?: boolean;
  views_count: number;
  favorites_count: number;
  /** The seller holds this live ad for a buyer. */
  is_reserved?: boolean;
  primary_image: Media | null;
  location_slug: string;
  category_slug: string;
  /** The strongest active paid promotion, null when none. */
  promotion?: PromotionType | null;
  published_at: string | null;
  created_at: string;
  /** Up to four key specs in the request language: the condition, then the category's card fields. */
  spec_chips?: AdSpecChip[];
}

/** One spec of a listing card; `key` is the custom-field key (or `condition`), stable across languages. */
export interface AdSpecChip {
  key: string;
  label: string;
  value: string;
}

export interface CreateAdRequest {
  category_id: string;
  location_id: string;
  latitude?: number | null;
  longitude?: number | null;
  title: string;
  description: string;
  price: number | null;
  price_type: PriceType;
  condition: AdCondition | null;
  custom_fields: Record<string, unknown>;
  ad_type?: AdType;
  shipping?: AdShipping;
  shipping_fee?: number | null;
  postal_code?: string | null;
  street?: string | null;
  show_full_address?: boolean;
}

export type UpdateAdRequest = Partial<CreateAdRequest>;

export type AdErrorCode =
  | 'AD_NOT_FOUND'
  | 'AD_NOT_PUBLISHABLE'
  | 'AD_IMAGES_TOO_MANY'
  | 'AD_IMAGE_NOT_FOUND'
  | 'AD_INVALID_STATUS_TRANSITION';

/**
 * Laravel-style paginated envelope used by every list endpoint that exposes
 * cursorless pagination (the ad feed + the owner-scoped `account/ads`).
 */
export interface PaginatedResponse<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    /** Counts per filter value of `GET /ads` and `GET /search`; absent on the `ids` lookup. */
    facets?: AdFacets;
  };
  links: {
    first: string | null;
    last: string | null;
    prev: string | null;
    next: string | null;
  };
}

// ── Search (Sprint 6) ──────────────────────────────────────────────────────
// The search domain reuses `AdSummary` for results — its public shape — and
// adds the faceted-search envelope on top. Saved searches let the user
// snapshot a parameter bag and rerun it from the account area.

export type SortMode = 'latest' | 'oldest' | 'price_asc' | 'price_desc';

/**
 * The full set of query parameters accepted by `GET /api/v1/search`. Each
 * field is optional: when absent the backend treats it as "no filter". Slug
 * + id duplicates exist because the URL is slug-driven but the backend will
 * accept either to keep call-sites flexible.
 */
export interface SearchQueryParams extends Record<string, unknown> {
  q?: string;
  category_id?: string;
  category_slug?: string;
  location_id?: string;
  location_slug?: string;
  price_min?: number;
  price_max?: number;
  condition?: AdCondition;
  price_type?: PriceType;
  ad_type?: AdType;
  shipping?: AdShipping;
  seller_type?: SellerType;
  /** Only `true` filters: ads a buyer can send a purchase request for. */
  buy_now?: boolean;
  sort?: SortMode;
  /** Distance search: the point and the radius (1-200 km) around it; the API needs all three. */
  lat?: number;
  lng?: number;
  radius_km?: number;
  page?: number;
  per_page?: number;
  /** Category-specific filters: { make: 'Toyota', year: { min: 2015 } }. */
  custom_fields?: CustomFieldsFilter;
}

export type CustomFieldsFilter = Record<
  string,
  string | { min?: number; max?: number }
>;

/** Count of matching ads per value; a value with no match is absent. */
export type FacetCounts = Record<string, number>;

/**
 * `meta.facets`: the ads per filter value of the current result set, with
 * every active filter applied, so a chosen value shows only itself. A count
 * that timed out arrives as `{}`: show no number then, never 0. `buy_now` is
 * keyed `"true"` / `"false"`; `custom_fields` only when a category is given.
 */
export interface AdFacets {
  ad_type: FacetCounts;
  shipping: FacetCounts;
  seller_type: FacetCounts;
  buy_now: FacetCounts;
  condition: FacetCounts;
  custom_fields?: Record<string, FacetCounts>;
}

/**
 * Aggregated counts returned alongside the result page so the UI can render
 * "147 in cars" badges next to filter rows. The keys are slugs (categories,
 * locations) or canonical enum values (conditions) — never display strings.
 */
export interface SearchFacets {
  categories: Record<string, number>;
  locations: Record<string, number>;
  price_buckets: { range: string; count: number }[];
  conditions: Record<AdCondition, number>;
}

export interface SearchResponse extends PaginatedResponse<AdSummary> {
  facets: SearchFacets;
}

export interface SearchSuggestion {
  text: string;
}

/**
 * One saved search row owned by the current user. `query_params` is the same
 * bag accepted by `runSearch` — the "Run" action just restores it onto the
 * URL.
 */
export interface SavedSearch {
  id: string;
  name: string;
  query_params: SearchQueryParams;
  /** Sends a `search.match` notification for every new matching ad. */
  alerts_enabled: boolean;
  created_at: string;
  updated_at: string;
}

/** `qbazaar-contracts/error-codes.md`: index down, saved search missing, invalid filters, saved-search limit. */
export type SearchErrorCode = 'SEARCH_001' | 'SEARCH_002' | 'SEARCH_003' | 'SEARCH_004';

// ── Favorites + Recently Viewed (Sprint 7) ─────────────────────────────────
// Favorites are a per-user toggle on an ad. The backend returns the new
// favorited state plus the total favorite count so the UI never has to guess.
// Recently-viewed entries are recorded silently on every ad-detail mount; an
// anonymous client sends a `X-Session-Id` header (UUID stored in localStorage)
// so the backend can stitch the history once the user signs in.

export interface FavoriteToggleResponse {
  favorited: boolean;
  count: number;
}

export interface FavoritedAdSummary extends AdSummary {
  favorited_at: string;
}

export interface RecentlyViewedAdSummary extends AdSummary {
  viewed_at: string;
}

export type FavoritesErrorCode = 'FAVORITE_AD_NOT_FOUND' | 'FAVORITE_FORBIDDEN';
export type RecentlyViewedErrorCode = 'RECENTLY_VIEWED_AD_NOT_FOUND';

// ── Messaging (Sprint 8) ───────────────────────────────────────────────────
// 1:1 buyer↔seller conversations scoped to a single ad. Real-time delivery is
// powered by Reverb (over the Pusher protocol); the shapes below mirror the
// `BE-8.x` contract additions and stay decoupled from the broadcaster.

export type MessageType = 'text' | 'image' | 'offer' | 'system' | 'purchase_request';

/**
 * Lean row used by the conversations index. The ad slice is kept small —
 * everything an inbox row needs (image, title, price headline) — so the list
 * stays light even with hundreds of conversations.
 */
export interface ConversationListItem {
  id: string;
  /** Null once the ad was deleted. */
  ad: {
    id: string;
    title: string;
    primary_image: Media | null;
    price: number | null;
    price_type: PriceType;
    currency: 'QAR';
    availability?: AdAvailability;
    available?: boolean;
  } | null;
  other_participant: {
    id: string;
    full_name: string;
    avatar_thumb_url: string | null;
  };
  last_message_preview: string | null;
  last_message_at: string | null;
  unread_count: number;
}

/**
 * Full conversation envelope returned by show/start endpoints. Extends the
 * list item with the buyer/seller ids so the client can decide which side of
 * the chat to render.
 */
export interface Conversation extends ConversationListItem {
  buyer_id: string;
  seller_id: string;
  created_at: string;
}

export interface Message {
  id: string;
  conversation_id: string;
  sender_id: string;
  body: string;
  /** Set on system lines, which the API words itself; the `body` is in the language of the request. */
  message_key?: string | null;
  type: MessageType;
  read_at: string | null;
  created_at: string;
  sender: {
    id: string;
    full_name: string;
    avatar_thumb_url: string | null;
  };
  /** The photo of an `image` message. */
  media?: ChatImage | null;
  /**
   * Populated when `type === 'offer'`. The backend bundles the offer envelope
   * onto the message so the chat timeline can render the offer card inline
   * without an extra round-trip.
   */
  offer?: Offer | null;
}

/** Photo of an `image` chat message; the URLs are signed and expire. */
export interface ChatImage {
  id: string;
  url: string;
  /** Null until the API has stripped the photo's metadata; `url` stands in meanwhile. */
  original_url: string | null;
  /** False while `url` would still answer 404; absent in older cached answers, which count as ready. */
  is_ready?: boolean;
  mime_type: string;
  size_bytes: number;
}

export interface UnreadCountResponse {
  total: number;
}

/**
 * Messaging codes of qbazaar-contracts/error-codes.md: blocked, rate limit,
 * flagged content, conversation not found, not a participant, own ad,
 * message not found, seller does not accept chat.
 */
export type MessagingErrorCode =
  | 'MSG_001'
  | 'MSG_002'
  | 'MSG_003'
  | 'MSG_004'
  | 'MSG_005'
  | 'MSG_006'
  | 'MSG_007'
  | 'MSG_008';

// ── Offers (Sprint 9) ──────────────────────────────────────────────────────
// Buyer-initiated price offers attached to a conversation. The lifecycle is
// pending → accepted | rejected | withdrawn | expired and the same Echo
// channel (`conversation.{id}`) broadcasts every state change.

export type OfferStatus =
  | 'pending'
  | 'accepted'
  | 'rejected'
  | 'withdrawn'
  | 'expired';

export interface Offer {
  id: string;
  conversation_id: string;
  ad_id: string;
  buyer_id: string;
  seller_id: string;
  message_id: string | null;
  /** Amount in QAR. The server emits this as a string decimal; the API
   *  client coerces it into a number before it reaches consumers. */
  amount: number;
  currency: 'QAR';
  note: string | null;
  status: OfferStatus;
  expires_at: string;
  accepted_at: string | null;
  rejected_at: string | null;
  withdrawn_at: string | null;
  created_at: string;
  /** Convenience flag computed server-side so the UI can decide whether to
   *  show "accept/reject" (seller) or "withdraw" (buyer). */
  viewer_role: 'buyer' | 'seller';
}

export interface CreateOfferRequest {
  /** A decimal string ("1500.50") keeps the amount exact; the API accepts both. */
  amount: number | string;
  note?: string | null;
}

export type OfferErrorCode =
  | 'OFFER_NOT_FOUND'
  | 'OFFER_ACTIVE_EXISTS'
  | 'OFFER_OWN_AD'
  | 'OFFER_AD_NOT_ACTIVE'
  | 'OFFER_NOT_PENDING'
  | 'OFFER_FORBIDDEN';

// ── Notifications (Sprint 10) ──────────────────────────────────────────────
// The notifications center reuses the standard Laravel notifications table:
// every row carries the polymorphic `type` (FQCN) plus a stable `category`
// slug the UI can switch on. `cta_url` is the link to click when the row is
// pressed; `icon` is a lucide name resolved via DynamicIcon.

export interface Notification {
  id: string;
  type: string;
  category: string;
  title: string;
  body: string;
  cta_url: string | null;
  icon: string | null;
  read_at: string | null;
  created_at: string;
}

export type NotificationErrorCode =
  | 'NOTIFICATION_NOT_FOUND'
  | 'NOTIFICATION_FORBIDDEN';

// ── Reports (Sprint 10) ────────────────────────────────────────────────────
// User-initiated abuse reports against an ad, user, conversation or message.
// `category` is a stable slug rendered as a radio group in ReportDialog. The
// backend rate-limits duplicate reports per target/category.

export type ReportTarget = 'ad' | 'user' | 'conversation' | 'message';

export type ReportCategory =
  | 'spam'
  | 'fraud'
  | 'inappropriate'
  | 'offensive'
  | 'duplicate'
  | 'wrong_category'
  | 'other';

export type ReportStatus = 'pending' | 'reviewed' | 'dismissed' | 'actioned';

export interface Report {
  id: string;
  /** Public reference the reporter quotes, like "R-7K2M9Q4X". */
  reference: string;
  target_type: ReportTarget;
  target_id: string;
  category: ReportCategory;
  category_label: { ar: string; en: string };
  description: string | null;
  status: ReportStatus;
  /** Already localized by the API. */
  status_label: string;
  outcome: 'actioned' | 'dismissed' | null;
  closed_at: string | null;
  created_at: string;
}

export interface MakeReportRequest {
  target_type: ReportTarget;
  target_id: string;
  category: ReportCategory;
  description?: string;
}

/** REPORT_001 reporting yourself, REPORT_002 a repeat within the window, REPORT_003 an unknown target, REPORT_004 a report that is not yours. */
export type ReportErrorCode = 'REPORT_001' | 'REPORT_002' | 'REPORT_003' | 'REPORT_004';

// ── CMS Pages / Help center / Support (Sprint 12) ──────────────────────────
// Pages are admin-authored static content (about, terms, privacy, contact).
// Help articles are categorised long-form content surfaced through search.
// Support tickets are a lightweight contact-us channel with replies.

/**
 * One row in the public pages index. `body` is intentionally omitted from the
 * list shape — the index endpoint is cheap to render and the body comes back
 * with the detail call.
 */
export interface PageListItem {
  id: string;
  slug: string;
  title: LocalizedString;
  display_order: number;
}

export interface Page extends PageListItem {
  body: LocalizedString;
  meta_description: LocalizedString | null;
  published_at: string | null;
}

export interface HelpCategory {
  id: string;
  slug: string;
  name: LocalizedString;
  description: LocalizedString | null;
  /** Lucide-react icon name, resolved via DynamicIcon. */
  icon: string | null;
  display_order: number;
  articles_count?: number;
}

export interface HelpArticleListItem {
  id: string;
  slug: string;
  title: LocalizedString;
  excerpt: LocalizedString | null;
  display_order: number;
}

export interface HelpArticle extends HelpArticleListItem {
  body: LocalizedString;
  views_count: number;
  category: {
    id: string;
    slug: string;
    name: LocalizedString;
    icon: string | null;
  };
}

export type SupportTicketStatus =
  | 'open'
  | 'in_progress'
  | 'waiting_user'
  | 'resolved'
  | 'closed';

export type SupportTicketCategory =
  | 'general'
  | 'billing'
  | 'technical'
  | 'abuse'
  | 'feedback'
  | 'other';

export type SupportTicketPriority = 'low' | 'normal' | 'high' | 'urgent';

export interface SupportTicketListItem {
  id: string;
  subject: string;
  category: SupportTicketCategory;
  status: SupportTicketStatus;
  priority: SupportTicketPriority;
  last_replied_at: string | null;
  replies_count: number;
  created_at: string;
}

export interface SupportReply {
  id: string;
  author: { id: string; name: string; is_staff: boolean };
  body: string;
  created_at: string;
}

export interface SupportTicket extends SupportTicketListItem {
  body: string;
  email: string | null;
  replies: SupportReply[];
}

export interface MakeSupportTicketRequest {
  subject: string;
  category: SupportTicketCategory;
  body: string;
  email?: string;
}

/** Page not found (qbazaar-contracts/error-codes.md). */
export type CmsErrorCode = 'CMS_001';

/** Article not found, help category not found. */
export type HelpErrorCode = 'HELP_001' | 'HELP_002';

export type SupportErrorCode =
  /** Ticket not found. */
  | 'TICKET_001'
  /** Not allowed to act on this ticket. */
  | 'TICKET_002'
  /** Invalid status change, e.g. a reply to a closed ticket. */
  | 'TICKET_003';
