<?php

declare(strict_types=1);

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');

/*
|--------------------------------------------------------------------------
| MariaDB group
|--------------------------------------------------------------------------
|
| Production runs MariaDB, the default suite SQLite, which accepts SQL that
| MariaDB rejects (a bare reserved word once took /ads down). CI's
| "API · MariaDB" job runs these files there as well. A test file that
| exercises raw SQL, facets, filters, sorting, JSON columns, LIKE, locking,
| money math or date functions belongs in this list (DEV-SETUP.md §5).
|
*/

pest()->group('mariadb')->in(
    // Catalog: facets, filters, JSON custom fields, keyword LIKE, sorting, window functions.
    'Feature/Search/CatalogFiltersTest.php',
    'Feature/Search/CatalogFilterOperationsTest.php',
    'Feature/Search/SearchCollectionDriverTest.php',
    'Feature/Search/SearchDriverGuardTest.php',
    'Feature/Search/SearchEngineFacetsTest.php',
    'Feature/Search/GeoAndPopularitySearchTest.php',
    'Feature/Search/SavedSearchesTest.php',
    'Feature/Ads/AdIndexEndpointTest.php',
    'Feature/Ads/PublicFeedSortTest.php',
    'Feature/Ads/HierarchicalFilteringTest.php',
    'Feature/Ads/BuyNowRuleParityTest.php',
    'Feature/Ads/FeaturedFeedTest.php',
    'Feature/Ads/SimilarFeedTest.php',
    'Feature/Categories/CategoryPageEndpointTest.php',
    'Feature/Categories/CategoryAdCountsTest.php',
    'Feature/Categories/CategoryFiltersEndpointTest.php',
    'Feature/Home/HomeFeedEndpointTest.php',
    'Feature/Home/HomeCurationTest.php',
    'Feature/Home/HomeRecommendedTest.php',
    'Feature/Home/SellerLocationTest.php',
    'Feature/Users/CompaniesDirectoryTest.php',
    'Feature/Users/CompaniesDirectoryFiltersTest.php',
    'Feature/Users/UserAdsEndpointTest.php',
    'Feature/Users/UserAdsFiltersTest.php',
    // Counters, raw CASE updates, insert-or-ignore, bulk inserts and unique races.
    'Feature/Ads/AdViewBufferTest.php',
    'Feature/Ads/ExpiryJobTest.php',
    'Feature/Ads/RenewEndpointTest.php',
    'Feature/Ads/MarkSoldEndpointTest.php',
    'Feature/Ads/ReserveAdEndpointTest.php',
    'Feature/Users/SellerAdsCountTest.php',
    'Feature/Users/BlockEndpointTest.php',
    'Feature/Favorites/FavoriteToggleEndpointTest.php',
    'Feature/Favorites/IdempotentFavoriteEndpointsTest.php',
    'Feature/Favorites/FavoriteCategoriesTest.php',
    'Feature/Messaging/InboxCountersTest.php',
    'Feature/Messaging/StartConversationRaceTest.php',
    'Feature/Messaging/SendMessageEndpointTest.php',
    'Feature/Messaging/MessagesIndexEndpointTest.php',
    'Feature/Messaging/MarkReadEndpointTest.php',
    'Feature/Messaging/UnreadCountEndpointTest.php',
    'Feature/Messaging/HideConversationsEndpointTest.php',
    'Feature/Account/DataExportEndpointTest.php',
    'Feature/Account/DeleteAccountJobTest.php',
    'Feature/LoadTest/LoadFixturesCommandTest.php',
    // Money and locks: ledger, wallet, orders, offers, promotions, ratings.
    'Feature/Ledger/LedgerServiceTest.php',
    'Feature/Ledger/LedgerRecipesTest.php',
    'Feature/Ledger/LedgerReconciliationTest.php',
    'Feature/Wallet/WalletEndpointTest.php',
    'Feature/Wallet/WithdrawalEndpointTest.php',
    'Feature/Wallet/SettlementEndpointTest.php',
    'Feature/Orders/OrderPlacementTest.php',
    'Feature/Orders/OrderCheckoutEndpointTest.php',
    'Feature/Orders/OrderEndpointTest.php',
    'Feature/Orders/OrderTransitionServiceTest.php',
    'Feature/Orders/OrderDisputeTest.php',
    'Feature/Orders/EscrowReleaseTest.php',
    'Feature/Orders/PurchaseRequestEndpointTest.php',
    'Feature/Offers/MakeOfferEndpointTest.php',
    'Feature/Offers/AcceptOfferEndpointTest.php',
    'Feature/Offers/OffersListEndpointTest.php',
    'Feature/Offers/OfferExpiryJobTest.php',
    'Feature/Offers/OfferTransitionGuardsTest.php',
    'Feature/Promotions/PromotionLifecycleTest.php',
    'Feature/Promotions/PromotionEndpointsTest.php',
    'Feature/Reviews/ReviewEndpointTest.php',
    // Admin: dashboard date series, revenue buckets, list search and sorting, position updates.
    'Feature/Manage/AdminSearchLiteralTest.php',
    'Feature/Manage/AdminHomeDashboardTest.php',
    'Feature/Manage/AdminHomeChartsTest.php',
    'Feature/Manage/AdminHomeEngagementTest.php',
    'Feature/Manage/AdminRevenueTest.php',
    'Feature/Manage/FinanceAdminTest.php',
    'Feature/Manage/AdminStatementPageTest.php',
    'Feature/Manage/CommissionRatesAdminTest.php',
    'Feature/Manage/AdminOrdersListTest.php',
    'Feature/Manage/AdminUserPagesTest.php',
    'Feature/Manage/AdminAdDealPanelTest.php',
    'Feature/Manage/AdminBroadcastTest.php',
    'Feature/Manage/AdminReportShowTest.php',
    'Feature/Manage/Moderation/ReviewQueueTest.php',
    'Feature/Manage/Moderation/ReportSanctionTest.php',
    'Feature/Manage/Moderation/OfferAdminTest.php',
    'Feature/Manage/AdminCategoryFieldsTest.php',
    'Feature/Manage/AdminTaxonomySafeDeleteTest.php',
    'Feature/Manage/AdminCompaniesTest.php',
    'Feature/Manage/AdminHomeSectionsTest.php',
    'Feature/Account/AccountSummaryEndpointTest.php',
    'Feature/Auth/ExactAccountLookupTest.php',
    'Feature/Auth/ExactResetAndStaffLoginTest.php',
);

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

require_once __DIR__ . '/SmsTestHelpers.php';
