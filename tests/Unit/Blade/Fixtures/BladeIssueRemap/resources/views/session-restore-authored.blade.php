@php $value = 5; @endphp
@session('status') {{ $value }} @endsession
@php if (isset($__sessionPrevious) && !empty($__sessionPrevious)) { $value = array_pop($__sessionPrevious); } @endphp
