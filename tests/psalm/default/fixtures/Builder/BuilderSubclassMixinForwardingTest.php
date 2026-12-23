<?php declare(strict_types=1);

use App\Builders\AppointmentBuilder;
use App\Models\Appointment;

/**
 * Issue #1140: a user Eloquent\Builder subclass that declares its own `@mixin <Model>`
 * (here AppointmentBuilder `@mixin Appointment`) must still resolve Query\Builder-forwarded
 * methods (whereNotNull, orWhereNull, orderBy, ...).
 *
 * Psalm looks a member up in the class's own mixins, then in its parent's: the inherited
 * `@mixin Query\Builder` of Eloquent\Builder is still found after the subclass's own
 * `@mixin Appointment`, which only adds model members (vimeo/psalm#13671, vimeo/psalm#13694).
 *
 * The receiver-typed-as-builder form below is the analysis equivalent of the `$this->...`
 * calls inside AppointmentBuilder's own methods — the receiver type is identical.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1140
 */

/** Forwarded Query\Builder methods resolve on the custom builder and preserve its type. */
function appt_forwarded_on_builder(AppointmentBuilder $b): void
{
    $_whereNotNull = $b->whereNotNull('completed_at');
                                                                      

    $_orWhereNull = $b->orWhereNull('completed_at'); \Psalm\Testing\assertType('AppointmentBuilder', $_whereNotNull);
                                                                     

    $_orderBy = $b->orderBy('scheduled_at'); \Psalm\Testing\assertType('AppointmentBuilder', $_orWhereNull);
                                                                  \Psalm\Testing\assertType('AppointmentBuilder', $_orderBy);
}

/**
 * The re-injected Query\Builder mixin must NOT displace the user's `@mixin Appointment`:
 * model attributes must still resolve on builder instances (the reason the user added the
 * mixin). Guards against a fix that resolves query methods by dropping the model mixin.
 */
function appt_model_surface_preserved(AppointmentBuilder $b): void
{
    $_attr = $b->scheduled_at;
                                                   \Psalm\Testing\assertType('string', $_attr);
}

/** Chaining a forwarded method into a builder-only method keeps the custom builder type. */
function appt_chain_preserves_builder(AppointmentBuilder $b): void
{
    $_result = $b->whereNotNull('completed_at')->incomplete();
                                                                 \Psalm\Testing\assertType('AppointmentBuilder', $_result);
}

/** Forwarded method resolves on the builder returned from Model::query(). */
function appt_forwarded_via_query(): void
{
    $_result = Appointment::query()->whereNotNull('completed_at');
                                                                 \Psalm\Testing\assertType('AppointmentBuilder', $_result);
}

/** Negative: a genuinely undefined method on the builder must still be reported. */
function appt_undefined_method_still_reported(AppointmentBuilder $b): void
{
    $b->completelyFakeMethod(); // error: UndefinedMagicMethod "Magic method App\Builders\AppointmentBuilder::completelyfakemethod does not exist"
}

/**
 * Negative on the model surface: resolution that descends through `@mixin Appointment` must
 * still reject a fake method on the model (the issue's symptom was reported on the model).
 */
function appt_undefined_method_on_model_still_reported(Appointment $m): void
{
    $m->completelyFakeMethod(); // error: UndefinedMagicMethod "Magic method App\Models\Appointment::completelyfakemethod does not exist"
}
?>
