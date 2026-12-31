<?php

declare(strict_types=1);

use Docuccino\Core\Facts\OpenApiFact;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Laravel\Facades\Docuccino;
use Docuccino\Laravel\Tests\Fixtures\DirectWrites\InternalOwnerExtension;
use Docuccino\Laravel\Tests\Fixtures\DirectWrites\SuspendedAccountExtension;
use Docuccino\Laravel\Tests\Fixtures\DirectWrites\TenantHeaderExtension;
use Docuccino\Laravel\Tests\Support\BundledBuild;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Workbench\App\Http\Controllers\FormController;

/*
 * An application's own extension writes straight onto an operation and states no fact. The bundle has what it wrote
 * all the same, so the document made of the bundle alone is the one that was built.
 */
beforeEach(function (): void {
    app()->instance(TypeEngine::class, WorkbenchEngine::make());
    config()->set('json-api-paginate', require dirname(__DIR__, 4).'/vendor/spatie/laravel-json-api-paginate/config/json-api-paginate.php');
});

it('sends what an application\'s extensions write, each at its place', function (): void {
    Docuccino::extend(TenantHeaderExtension::class);
    Docuccino::extend(SuspendedAccountExtension::class);
    Docuccino::extend(InternalOwnerExtension::class);
    [$json, $built] = BundledBuild::collect();

    $sent = [];
    foreach (json_decode($json, true)['operations'] as $operation) {
        foreach ($operation['facts'] as $fact) {
            if ($fact['fact'] === OpenApiFact::KIND && $fact['producer'] === 'integration:shop' && $operation['method'] === 'GET') {
                $sent[$operation['path']][$fact['target']] = $fact['value'];
            }
        }
    }
    $header = [
        '/parameters/header:X-Tenant/description' => 'The tenant to act for.',
        '/parameters/header:X-Tenant/required' => true,
        '/parameters/header:X-Tenant/schema/type' => 'string',
    ];

    expect($sent)->toBe([
        '/api/forms' => [
            ...$header,
            '/responses/403/description' => 'The account is suspended.',
            '/responses/403/content/application~1json/schema/properties/reason/type' => 'string',
            '/x-internal-owner' => 'forms-team',
            '/responses/200/description' => 'The forms, as the forms team keeps them.',
        ],
        '/api/forms/{form}' => $header,
    ])->and($built[0])->toContain('X-Tenant')
        ->and(BundledBuild::compiled($json)[0])->toBe($built[0]);
});

it('sends the server a route on its own host is given', function (): void {
    app('router')->domain('{tenant}.example.com')->get('api/zz-hosted', [FormController::class, 'index'])->whereIn('tenant', ['acme', 'globex']);
    [$json, $built] = BundledBuild::collect();
    $sent = array_column(json_decode($json, true)['operations'], 'facts', 'path')['/api/zz-hosted'];
    $published = json_decode($built[0], true)['paths']['/api/zz-hosted']['get'];

    expect($published)->toHaveKey('servers')
        ->and(array_values(array_filter(array_column($sent, 'servers'))))->toBe([$published['servers']]);
});
