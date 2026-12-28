@php /** @var \IndirectMethodReferencesFixture\Models\Remark $remark */ @endphp
{{ $remark->replies()->forwardedFromTemplate()->count() }}
