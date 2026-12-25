@auth('staff')
    {{ auth('member')->user()->name }}
@endauth
@auth('member')
    member
@endauth
{{ auth('member')->user()->name }}
@guest('member')
    {{ auth('member')->user()->name }}
@endguest
@auth
    {{ auth('member')->user()->name }}
@endauth
{{ auth('staff')->check() ? auth('member')->user()->name : '' }}
