{!! request()->input('name') !!}
<?php echo request()->input('raw'), request()->input('second'); ?>
<?= request()->input('short') ?>
@include('html-partial')
@php
    echo request()->input('echo');
    print request()->input('print');
    (static function (): void { echo request()->input('closure'); })();
    (static fn(): int => print request()->input('arrow'))();
    file_get_contents((string) request()->input('path'));
    response()->make(request()->input('body'));
    /** @var \Illuminate\Foundation\Auth\User $user */
    echo $user->getAuthPassword();
    function outputFromNamedFunction(): void { echo request()->input('function'); }
    class NamedRenderer { public static function render(): void { echo request()->input('named'); } }
    (new class { public function render(): void { echo request()->input('anonymous'); } })->render();
@endphp
@json(request()->input('json'), 0)
