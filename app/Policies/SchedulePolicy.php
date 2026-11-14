<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Employee;

/**
 * Who may change whose hours — asked once, answered once.
 *
 * There are three screens that need this answer (the dashboard, /me and
 * /work) and two guards behind them (`admin` and `employee`). That is six
 * places for a rule to be written slightly differently, which is how a barber
 * ends up able to mark a colleague off by editing an id in a URL. So the rule
 * lives here, every screen calls it, and the tests point at this class rather
 * than at six controllers.
 *
 * Pure booleans on purpose. It decides; the caller aborts. A policy that
 * throws HTTP responses cannot be used by a console command or a test without
 * pretending to be a request.
 *
 * THE RULE
 *   Admin        everything, for everyone. The dashboard is the owner's.
 *   Manager      everything, for everyone, plus the shop's own settings.
 *   Barber       their own weekly hours and their own day overrides. Nothing
 *                else: not a colleague's, not the shop's hours, not the
 *                closures, and not assigning a booking to anybody.
 *   Nobody       no.
 */
class SchedulePolicy
{
    /**
     * May this actor look at that barber's schedule?
     *
     * Reading is the same rule as writing here. A barber has no business
     * knowing which afternoons a colleague has taken off — that is between
     * the colleague and Ahmed — and the whole-shop view a manager gets is a
     * different screen with its own gate.
     */
    public function view(Admin|Employee|null $actor, Employee $target): bool
    {
        return $this->manage($actor, $target);
    }

    /** May this actor change that barber's weekly hours or day overrides? */
    public function manage(Admin|Employee|null $actor, Employee $target): bool
    {
        if ($actor instanceof Admin) {
            return true;
        }

        if (! $actor instanceof Employee) {
            return false;
        }

        if ($actor->isManager()) {
            return true;
        }

        /*
         * Their own, and only their own.
         *
         * Compared as integers after a null check rather than with ==: a
         * target with no id must never match an actor with no id, which is
         * exactly the shape an unsaved model arrives in.
         */
        return $actor->getKey() !== null
            && $target->getKey() !== null
            && (int) $actor->getKey() === (int) $target->getKey();
    }

    /**
     * May this actor change the shop itself — opening hours, the booking
     * dials, the holiday list?
     *
     * Never a barber, however much of their own schedule they own. These are
     * the shop's trading hours, and they belong to whoever carries the lease.
     */
    public function manageShop(Admin|Employee|null $actor): bool
    {
        if ($actor instanceof Admin) {
            return true;
        }

        return $actor instanceof Employee && $actor->isManager();
    }

    /**
     * May this actor hand an unassigned booking to a barber?
     *
     * Same answer as the shop's settings, and for the same reason: giving a
     * customer to a chair is a decision about the whole shop's day.
     */
    public function assignBookings(Admin|Employee|null $actor): bool
    {
        return $this->manageShop($actor);
    }

    /**
     * How a write by this actor should be stamped into set_by_type.
     *
     * Null when the actor is neither, so a write with no author records none
     * rather than inventing one.
     */
    public function authorType(Admin|Employee|null $actor): ?string
    {
        return match (true) {
            $actor instanceof Admin => \App\Models\EmployeeDayOverride::BY_ADMIN,
            $actor instanceof Employee => \App\Models\EmployeeDayOverride::BY_EMPLOYEE,
            default => null,
        };
    }
}
