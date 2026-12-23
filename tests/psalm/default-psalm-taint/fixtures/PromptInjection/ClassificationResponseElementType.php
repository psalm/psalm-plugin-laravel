<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\ClassificationResponseElementType;

use Laravel\Ai\Responses\ClassificationResponse;
use Laravel\Ai\Responses\Data\Answer;

// The stub redeclares ClassificationResponse, and Psalm replaces the vendor docblock return
// types with the stub's, so the element generics must be restated there.
function iterateResponse(ClassificationResponse $response): array
{
    $rows = [];

    foreach ($response as $answer) {
                                                       
        $rows[] = $answer->toArray(); \Psalm\Testing\assertType('Answer', $answer);
    }

    return $rows;
}

function collectResponse(ClassificationResponse $response): array
{
    $answers = $response->collect()->all();
                                                                    \Psalm\Testing\assertType('array<string, Answer>', $answers);

    return $answers;
}
?>
