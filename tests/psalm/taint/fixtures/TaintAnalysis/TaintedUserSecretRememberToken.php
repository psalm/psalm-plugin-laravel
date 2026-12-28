<?php declare(strict_types=1);

function leakRememberToken(\Illuminate\Foundation\Auth\User $user): void {
    $token = $user->getRememberToken();

    echo $token; // error: TaintedUserSecret "Detected tainted user secret leaking"
}
?>
