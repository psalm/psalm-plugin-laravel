<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use IndirectMethodReferencesFixture\Conventions\GlobalAliasSubscriber;
use IndirectMethodReferencesFixture\Conventions\InheritingSubscriber;
use IndirectMethodReferencesFixture\Conventions\KeyedMapSubscriber;
use IndirectMethodReferencesFixture\Conventions\MapSubscriber;
use IndirectMethodReferencesFixture\Conventions\OwnBus;
use IndirectMethodReferencesFixture\Conventions\OwnBusSubscriber;
use IndirectMethodReferencesFixture\Conventions\PairSubscriber;
use IndirectMethodReferencesFixture\Conventions\RewrittenSubscriber;

Event::subscribe(PairSubscriber::class);
Event::subscribe(MapSubscriber::class);
Event::subscribe(InheritingSubscriber::class);
Event::subscribe(RewrittenSubscriber::class);
Event::subscribe('IndirectMethodReferencesFixture\\Conventions\\StringRegisteredSubscriber');
OwnBus::subscribe(OwnBusSubscriber::class);
\Event::subscribe(GlobalAliasSubscriber::class);
Event::subscribe(KeyedMapSubscriber::class);
