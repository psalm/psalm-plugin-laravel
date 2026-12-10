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
