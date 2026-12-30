<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index');
$routes->get('/health', 'Health::index');
$routes->get('/login', 'AuthController::loginForm');
$routes->post('/login', 'AuthController::login', ['filter' => 'loginRateLimit:login,10,300']);
$routes->get('/logout', 'AuthController::logout');
$routes->get('/app', 'AppShellController::index', ['filter' => 'authSession']);
$routes->get('/s/(:segment)', 'NfcController::scan/$1', ['filter' => 'rateLimit:nfc-scan,30,60']);
$routes->get('/s/(:segment)/(:num)', 'NfcController::result/$1/$2', ['filter' => 'rateLimit:nfc-result,60,60']);

$routes->group('api', ['filter' => 'authSession'], static function ($routes) {
    $routes->get('me', 'Api\ProfileController::show');
    $routes->get('users', 'Api\UsersController::index', ['filter' => 'adminOnly']);
    $routes->get('push/config', 'Api\PushSubscriptionsController::config');
    $routes->get('today', 'Api\TodayController::index');
    $routes->get('history', 'Api\HistoryController::index');
    $routes->get('stats/weekly', 'Api\StatsController::weekly');
    $routes->get('stats/monthly', 'Api\StatsController::monthly');
    $routes->get('quick-actions', 'Api\QuickActionsController::index');
    $routes->get('nfc-tags', 'Api\NfcTagsController::index');
    $routes->get('containers', 'Api\ContainersController::index');
    $routes->get('drink-types', 'Api\DrinkTypesController::index');
    $routes->get('notification-targets', 'Api\NotificationTargetsController::index');
    $routes->get('notification-rules', 'Api\NotificationRulesController::index');
    $routes->get('push-subscriptions', 'Api\PushSubscriptionsController::index');
    $routes->get('export.csv', 'Api\ExportController::csv');
    $routes->get('export.json', 'Api\ExportController::json');

    $routes->group('', ['filter' => 'apiCsrf'], static function ($routes) {
        $writeFilter = ['filter' => 'rateLimit:api-write,120,60'];

        $routes->patch('me', 'Api\ProfileController::update', $writeFilter);
        $routes->post('me/password', 'Api\ProfileController::changePassword', ['filter' => 'rateLimit:password,10,300']);
        $routes->post('users', 'Api\UsersController::create', ['filter' => ['adminOnly', 'rateLimit:api-write,120,60']]);
        $routes->patch('users/(:num)', 'Api\UsersController::update/$1', ['filter' => ['adminOnly', 'rateLimit:api-write,120,60']]);
        $routes->post('push-subscriptions', 'Api\PushSubscriptionsController::create', $writeFilter);
        $routes->delete('push-subscriptions', 'Api\PushSubscriptionsController::deleteAll', $writeFilter);
        $routes->delete('push-subscriptions/(:num)', 'Api\PushSubscriptionsController::delete/$1', $writeFilter);

        $routes->post('intake', 'Api\IntakeController::create', $writeFilter);
        $routes->patch('intake/(:num)', 'Api\IntakeController::update/$1', $writeFilter);
        $routes->post('intake/(:num)/undo', 'Api\IntakeController::undo/$1', $writeFilter);
        $routes->delete('intake/(:num)', 'Api\IntakeController::delete/$1', $writeFilter);

        $routes->post('quick-actions', 'Api\QuickActionsController::create', $writeFilter);
        $routes->patch('quick-actions/order', 'Api\QuickActionsController::reorder', $writeFilter);
        $routes->patch('quick-actions/(:num)', 'Api\QuickActionsController::update/$1', $writeFilter);
        $routes->delete('quick-actions/(:num)', 'Api\QuickActionsController::delete/$1', $writeFilter);

        $routes->post('nfc-tags', 'Api\NfcTagsController::create', $writeFilter);
        $routes->patch('nfc-tags/(:num)', 'Api\NfcTagsController::update/$1', $writeFilter);
        $routes->post('nfc-tags/(:num)/address', 'Api\NfcTagsController::replaceAddress/$1', $writeFilter);
        $routes->delete('nfc-tags/(:num)', 'Api\NfcTagsController::delete/$1', $writeFilter);

        $routes->post('containers', 'Api\ContainersController::create', $writeFilter);
        $routes->patch('containers/(:num)', 'Api\ContainersController::update/$1', $writeFilter);
        $routes->delete('containers/(:num)', 'Api\ContainersController::delete/$1', $writeFilter);

        $routes->post('drink-types', 'Api\DrinkTypesController::create', $writeFilter);
        $routes->patch('drink-types/(:num)', 'Api\DrinkTypesController::update/$1', $writeFilter);
        $routes->delete('drink-types/(:num)', 'Api\DrinkTypesController::delete/$1', $writeFilter);

        $routes->post('notification-targets', 'Api\NotificationTargetsController::create', $writeFilter);
        $routes->patch('notification-targets/(:num)', 'Api\NotificationTargetsController::update/$1', $writeFilter);
        $routes->delete('notification-targets/(:num)', 'Api\NotificationTargetsController::delete/$1', $writeFilter);

        $routes->post('notification-rules', 'Api\NotificationRulesController::create', $writeFilter);
        $routes->patch('notification-rules/(:num)', 'Api\NotificationRulesController::update/$1', $writeFilter);
        $routes->post('notification-rules/(:num)/test', 'Api\NotificationRulesController::test/$1', ['filter' => 'rateLimit:notify-test,10,60']);
        $routes->delete('notification-rules/(:num)', 'Api\NotificationRulesController::delete/$1', $writeFilter);
    });
});
