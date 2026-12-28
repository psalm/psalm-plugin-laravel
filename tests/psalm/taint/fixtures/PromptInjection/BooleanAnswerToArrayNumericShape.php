<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function renderProbability(\Laravel\Ai\Responses\Data\BooleanAnswer $answer): void {
    // The only element is a native float, which cannot carry an injection payload.
    echo $answer->toArray()['probability'];
}
?>
