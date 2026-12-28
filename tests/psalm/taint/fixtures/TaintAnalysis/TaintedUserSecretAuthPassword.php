<?php declare(strict_types=1);

function leakPasswordHash(\Illuminate\Foundation\Auth\User $user): void {
    $hash = $user->getAuthPassword();

    echo $hash; // error: TaintedUserSecret "Detected tainted user secret leaking"
}
?>
