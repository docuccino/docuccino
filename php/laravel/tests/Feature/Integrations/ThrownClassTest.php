<?php

declare(strict_types=1);

use App\Exceptions\ArmScopedRenderer;
use App\Http\Controllers\ThrownClassController;
use Docuccino\Core\Inference\ActionAnalysis;
use Docuccino\Core\Inference\DType\ArrayShapeField;
use Docuccino\Core\Inference\DType\ArrayShapeT;
use Docuccino\Core\Inference\DType\ClassT;
use Docuccino\Core\Inference\DType\LiteralT;
use Docuccino\Core\Inference\DType\ScalarT;
use Docuccino\Core\Inference\ReturnSite;
use Docuccino\Core\Inference\SourceLocation;
use Docuccino\Core\Inference\ThrownException;
use Docuccino\Core\Inference\TypeEngine;
use Docuccino\Inference\PhpStan\Tests\Support\FixtureRunner;
use Docuccino\Laravel\Tests\Support\WorkbenchEngine;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The class an action's error is recorded as, held to the one Laravel hands a renderer when the action really
 * runs (`app/Http/Controllers/ThrownClassController.php`): a renderer choosing by class answers with one arm.
 */
beforeEach(function (): void {
    ensureFixtureAvailable(FixtureRunner::available());
    require_once fixtureSourcePath('app/Exceptions/ArmScopedRenderer.php');
    require_once fixtureSourcePath('app/Http/Controllers/ThrownClassController.php');
});

it('reads the arm PHP takes for the error an action throws', function (string $action, string $class, string $renderer): void {
    $throws = ActionAnalysis::fromArray(FixtureRunner::analyze('app/Http/Controllers/ThrownClassController.php', ThrownClassController::class, $action))->throws;
    expect(array_map(static fn (ThrownException $throw): string => $throw->exceptionFqcn, $throws))->toBe([$class]);

    $returns = ActionAnalysis::fromArray(FixtureRunner::analyzeCallable('app/Exceptions/ArmScopedRenderer.php', ArmScopedRenderer::class, $renderer, param: 'e', narrowType: $throws[0]->exceptionFqcn))->returns;
    expect($returns)->toHaveCount(1);
    $response = $returns[0]->type;
    assert($response instanceof ClassT);

    [$status, $body] = $class === NotFoundHttpException::class ? [404, ['missing' => true]] : [500, ['status' => 500]];
    $handed = null;
    app(ExceptionHandler::class)->renderable(static function (Throwable $e) use ($renderer, &$handed) {
        $handed = $e::class;

        return (new ArmScopedRenderer)->{$renderer}($e);
    });
    Route::get('refused', [ThrownClassController::class, $action]);
    $this->get('refused')->assertStatus($status)->assertExactJson($body);

    $member = array_key_first($body);
    expect($handed)->toBe($class)
        ->and($response->typeArgs[1])->toEqual(new LiteralT($status))
        ->and(schemaConverter()->convert($response->typeArgs[0])['properties'])->toHaveKey($member.'.const', $body[$member]);
})->with([
    'abort()' => ['aborted', NotFoundHttpException::class],
    'abort_if()' => ['abortedIf', NotFoundHttpException::class],
    'abort_unless()' => ['abortedUnless', NotFoundHttpException::class],
    'abort() at another status' => ['forbidden', HttpException::class],
    'the base class at a 404' => ['base', HttpException::class],
    'a class above them all' => ['failed', RuntimeException::class],
])->with([
    'match on the class' => ['missing'],
    'match on instanceof' => ['missingTested'],
    'if on instanceof' => ['missingFirst'],
])->group('fixture');

it('documents a 404 with the renderer registered for the class abort() throws', function (): void {
    // Laravel matches a render callback by the class it is typed for, so this one answers `abort(404)`.
    $callback = static fn (NotFoundHttpException $e) => response()->json(['missing' => $e->getStatusCode()], 404);
    $symbol = registerRenderCallback($callback, NotFoundHttpException::class);
    Route::get('api/refused', [ThrownClassController::class, 'aborted']);

    app()->instance(TypeEngine::class, WorkbenchEngine::make(
        [$symbol => new ActionAnalysis(returns: [new ReturnSite(new ClassT('Illuminate\\Http\\JsonResponse', [
            new ArrayShapeT([new ArrayShapeField('missing', ScalarT::int())]),
            new LiteralT(404),
        ]), new SourceLocation(''))])],
        analysisOverrides: [ThrownClassController::class.'::aborted' => ActionAnalysis::fromArray(
            FixtureRunner::analyze('app/Http/Controllers/ThrownClassController.php', ThrownClassController::class, 'aborted'),
        )],
    ));

    $document = generateDocument()->document->toArray();
    $content = resolveResponse($document, $document['paths']['/api/refused']['get']['responses']['404'])['content'];
    $sent = $this->getJson('api/refused')->assertStatus(404)->json();

    expect(array_keys(resolveSchema($document, $content['application/json']['schema'])['properties']))->toBe(array_keys($sent));
})->group('fixture');

it('takes a 404 a catch for its class takes, and leaves the refusal it does not', function (): void {
    $throws = ActionAnalysis::fromArray(FixtureRunner::analyze('app/Http/Controllers/ThrownClassController.php', ThrownClassController::class, 'caught'))->throws;

    Route::match(['get', 'post'], 'refused', [ThrownClassController::class, 'caught']);
    $this->getJson('refused')->assertStatus(200)->assertExactJson(['missing' => true]);
    $this->postJson('refused')->assertStatus(403);

    expect(array_map(static fn (ThrownException $throw): string => $throw->identityKey(), $throws))->toBe([HttpException::class.'@403']);
})->group('fixture');
