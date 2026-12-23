<?php /** @var \Illuminate\Database\Eloquent\Collection<int, covariant \ViewContractFixture\PivotTag> $tags */ ?>
@foreach ($tags as $tag)
<p>{{ $tags->contains($tag) ? 'yes' : 'no' }}</p>
@endforeach
