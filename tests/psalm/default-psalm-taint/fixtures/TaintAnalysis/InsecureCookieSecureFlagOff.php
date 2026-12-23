<?php declare(strict_types=1);

function remember(string $token): \Illuminate\Http\JsonResponse {
    return response()->json(['ok' => 1])->cookie('session', $token, 0, '/', null, false, true, false, 'Strict'); // error: InsecureCookie "The cookie is made without the secure flag, so it is also sent over plain HTTP"
}
?>
