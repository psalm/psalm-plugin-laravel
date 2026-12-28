<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use IndirectMethodReferencesFixture\Conventions\ListenedEvent;
use IndirectMethodReferencesFixture\Conventions\ListenerWithoutEventName;
use IndirectMethodReferencesFixture\Conventions\ListenerWithQueueName;
use IndirectMethodReferencesFixture\Conventions\PlainListener;
use IndirectMethodReferencesFixture\Conventions\SyncJobWithQueueName;

Event::listen(ListenedEvent::class, PlainListener::class);
Event::listen(ListenedEvent::class, ListenerWithQueueName::class);
Event::listen(ListenedEvent::class, ListenerWithoutEventName::class);

SyncJobWithQueueName::dispatchSync();
