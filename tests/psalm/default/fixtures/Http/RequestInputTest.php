<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

enum Status: string {
    case Active = 'active';
    case Inactive = 'inactive';
}

function it_returns_specific_enum_type(\Illuminate\Http\Request $request): Status {
    $status = $request->enum('status', Status::class);

    assertType('Status|null', $status);

    return $status ?? Status::Active;
}

function it_returns_enum_with_default(\Illuminate\Http\Request $request): Status {
    $status = $request->enum('status', Status::class, Status::Active);

    assertType('Status', $status);

    return $status;
}

function it_returns_typed_enums_array(\Illuminate\Http\Request $request): void {
    $statuses = $request->enums('statuses', Status::class);


    foreach ($statuses as $status) {
        echo $status->value;
    }
    assertType('array<array-key, Status>', $statuses);
}
?>
