<?php

declare(strict_types=1);

namespace Docuccino\Laravel\Tests\Support;

use Docuccino\Core\Extensions\Contracts\OperationPhase;
use Docuccino\Core\Extensions\Ordering\ExtensionOrder;
use Docuccino\Core\Facts\Fact;
use Docuccino\Core\Facts\ParameterFact;
use Docuccino\Laravel\Extensions\AttributeParametersExtension;

/**
 * Stands where {@see AttributeParametersExtension} does and writes everything a bundle says of a parameter, bar
 * the facts {@see BundledPathExtension} writes from its own place: whatever ran between the producers of them
 * states facts too. Equal priorities run in order of class name, which this one's would lose, so it has a higher one.
 */
#[ExtensionOrder(priority: 1)]
final class BundledParametersExtension extends BundledExtension
{
    public function phase(): OperationPhase
    {
        return OperationPhase::Parameters;
    }

    protected function writes(Fact $fact): bool
    {
        return $fact instanceof ParameterFact && ! BundledPathExtension::isFound($fact);
    }
}
