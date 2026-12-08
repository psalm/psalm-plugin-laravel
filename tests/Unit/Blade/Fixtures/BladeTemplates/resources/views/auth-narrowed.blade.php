@auth('member')
    {{ auth('member')->user()->name }}
@endauth
@guest('member')
    guest
@else
    {{ auth('member')->user()->label() }}
@endguest
@auth
    {{ auth()->user()->name }}
@endauth
{{ auth('member')->check() ? auth('member')->user()->name : '' }}
@if (auth('member')->check() && auth('member')->user()->name !== '')
    member
@endif
