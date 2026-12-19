{!! request()->input('name') !!}
@php
    file_get_contents((string) request()->input('path'));
    /** @var \Illuminate\Foundation\Auth\User $user */
    echo $user->getAuthPassword();
    function outputFromNamedFunction(): void { echo request()->input('function'); }
@endphp
