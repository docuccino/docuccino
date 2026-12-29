<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Tests\Support;

use Docuccino\Core\Extensions\Contracts\OperationPhase;
use Docuccino\Core\Extensions\Ordering\ExtensionOrder;
use Docuccino\Core\Facts\Fact;
use Docuccino\Core\Facts\ParameterFact;
use Docuccino\Laravel\Extensions\AttributeParametersExtension;
use Docuccino\Laravel\Extensions\SignedRouteParametersExtension;

/**
 * Stands where {@see SignedRouteParametersExtension} does and writes only what a bundle says, bar the facts
 * {@see BundledPathExtension} and {@see BundledPaginationExtension} write from their own places. Equal priorities run in order of class name,
 * which this one's would lose, so its place is stated.
 */
#[ExtensionOrder(priority: 1, after: [AttributeParametersExtension::class])]
class BundledParametersExtension extends BundledExtension
{
    public function phase(): OperationPhase
    {
        return OperationPhase::Parameters;
    }

    protected function writes(Fact $fact): bool
    {
        return $fact instanceof ParameterFact && ! BundledPathExtension::isFound($fact) && $fact->by->producer !== BundledPaginationExtension::PRODUCER;
    }
}
