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
    'Feature/Search/SavedSearchesTest.php',
    'Feature/Ads/AdIndexEndpointTest.php',
    'Feature/Ads/PublicFeedSortTest.php',
    'Feature/Ads/HierarchicalFilteringTest.php',
    'Feature/Ads/BuyNowRuleParityTest.php',
    'Feature/Ads/FeaturedFeedTest.php',
    'Feature/Ads/SimilarFeedTest.php',
    'Feature/Ads/AdViewBufferTest.php',
    'Feature/Categories/CategoryPageEndpointTest.php',
    'Feature/Categories/CategoryAdCountsTest.php',
    'Feature/Categories/CategoryFiltersEndpointTest.php',
    'Feature/Home/HomeFeedEndpointTest.php',
    'Feature/Users/CompaniesDirectoryTest.php',
    'Feature/Users/UserAdsEndpointTest.php',
    'Feature/Users/SellerAdsCountTest.php',
    // Counters, insert-or-ignore and unique races.
    'Feature/Users/BlockEndpointTest.php',
    'Feature/Favorites/FavoriteToggleEndpointTest.php',
    'Feature/Favorites/IdempotentFavoriteEndpointsTest.php',
    'Feature/Favorites/FavoriteCategoriesTest.php',
    'Feature/Messaging/InboxCountersTest.php',
    'Feature/Messaging/StartConversationRaceTest.php',
    // Money: ledger, wallet, orders, offers, promotions, ratings.
    'Feature/Ledger/LedgerServiceTest.php',
    'Feature/Ledger/LedgerRecipesTest.php',
    'Feature/Ledger/LedgerReconciliationTest.php',
    'Feature/Wallet/WalletEndpointTest.php',
    'Feature/Wallet/WithdrawalEndpointTest.php',
    'Feature/Wallet/SettlementEndpointTest.php',
    'Feature/Orders/OrderPlacementTest.php',
    'Feature/Orders/EscrowReleaseTest.php',
    'Feature/Offers/AcceptOfferEndpointTest.php',
    'Feature/Promotions/PromotionLifecycleTest.php',
    'Feature/Reviews/ReviewEndpointTest.php',
    // Dates and aggregates: dashboard series, revenue buckets, position updates.
    'Feature/Manage/AdminHomeDashboardTest.php',
    'Feature/Manage/AdminHomeChartsTest.php',
    'Feature/Manage/AdminHomeEngagementTest.php',
    'Feature/Manage/AdminRevenueTest.php',
    'Feature/Manage/AdminBroadcastTest.php',
    'Feature/Manage/AdminReportShowTest.php',
    'Feature/Manage/AdminTaxonomySafeDeleteTest.php',
    'Feature/Manage/AdminCompaniesTest.php',
    'Feature/Manage/AdminHomeSectionsTest.php',
    'Feature/Account/AccountSummaryEndpointTest.php',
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
