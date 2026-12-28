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
@auth('staff')
    staff
@elseauth('member')
    {{ auth('member')->user()->name }}
@endauth
{{ auth('member')->check() ? auth('member')->user()->name : '' }}
@if(auth('member')->guest() || auth('member')->user()->name === '')
    unnamed
@endif
