<?php
/**
 * @var string $q
 * @var list<string> $allowed
 */
?>
<div>
  {{ in_array($q, $allowed) ? 'echo' : '' }}
  {!! array_search($q, $allowed) !!}
  @php $inline = in_array($q, ['php-inline']); @endphp
  <?php $raw = array_keys($allowed, $q); ?>
  @if (in_array($q, ['directive-arg']))
    yes
  @endif
  @php
  $multi = in_array(
      $q,
      ['php-multiline'],
  );
  @endphp
  {{ in_array(
      $q,
      ['echo-multiline']
  ) ? 1 : 0 }}
  {{ in_array($q, ['@@escaped']) ? 1 : 0 }}
  {{ in_array($q, {{-- why --}} ['blade-comment']) ? 1 : 0 }}
  {{ in_array($q, ['@csrf']) ? 1 : 0 }}
  <x-alert :type="in_array($q, ['bound-attribute']) ? 'info' : 'warn'" />
  <x-alert type="{{ in_array($q, ['attr-echo']) ? 'info' : 'warn' }}" />
  <x-alert @class(["on" => in_array($q, ["tag-class"])]) />
  @include('untyped', ['name' => in_array($q, ['include-data']) ? 'a' : 'b'])
  {{ \in_array($q, $allowed) ? 'qualified' : '' }}
  {{ IN_ARRAY($q, $allowed) ? 'upper' : '' }}
  {{ in_array(needle: $q, haystack: $allowed) ? 'named' : '' }}
  {{ call_user_func_array('in_array', [$q, $allowed]) ? 'cufa' : '' }}
  @json(in_array($q, $allowed))
  @json(in_array($q,['json-nospace']))
  @inlist($q, ['passthrough'])
    vendor
  @endinlist
  @php $commentLike = in_array($q, ['{{-- vip --}}']); @endphp
  <x-alert @style(["display: none" => in_array($q, ["@@style-only"])]) />
  {{ in_array($q, ['@@outer(@@inner)']) ? 1 : 0 }}
</div>
