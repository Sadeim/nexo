<?php

namespace App\Http\Controllers\Portal;

use App\Exceptions\SlotUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Schedule\AddClosureRequest;
use App\Http\Requests\Schedule\SaveDayOverrideRequest;
use App\Http\Requests\Schedule\SaveShopSettingsRequest;
use App\Http\Requests\Schedule\SaveWeeklyHoursRequest;
use App\Models\Booking;
use App\Models\Employee;
use App\Models\ShopClosure;
use App\Policies\SchedulePolicy;
use App\Services\ScheduleBoard;
use App\Services\ScheduleConflicts;
use App\Services\ScheduleWriter;
use App\Services\ShopSettings;
use App\Support\ScheduleForm;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Hours, in the portal: a barber's own, anybody's if you are the manager, and
 * the shop's own settings.
 *
 * None of the rules are here. Validation is the shared form requests, the
 * permission question is SchedulePolicy, the write is ScheduleWriter and the
 * shapes the views draw are ScheduleBoard — all four of which the dashboard
 * uses too. What is left in this file is which screen to render and where to
 * go afterwards, which is the only part that differs between a phone and a
 * desk.
 *
 * ONE THING IS WORTH READING TWICE: subject(). Every write takes an
 * employee_id from the request, which is exactly the shape of a bug where a
 * barber edits a colleague by changing a number. It is resolved in one place,
 * checked against the policy, and a missing row is refused the same way a
 * colleague's is — so probing ids tells you nothing about who exists.
 */
class ScheduleController extends Controller
{
    public function __construct(
        private readonly ShopSettings $shop,
        private readonly ScheduleBoard $board,
        private readonly ScheduleWriter $writer,
        private readonly ScheduleConflicts $conflicts,
        private readonly SchedulePolicy $policy,
    ) {}

    // ---------- a barber's hours ----------

    /**
     * The hours editor as a screen of its own.
     *
     * A barber reaches their own from Profile, where it is the same partial
     * inlined; this route is what the manager's "Set hours" opens, and what a
     * bookmark lands on.
     */
    public function hours(?Employee $employee = null)
    {
        $subject = $this->subject($employee?->getKey());

        return view('portal.hours', $this->board->editorFor($subject, $this->me()));
    }

    public function saveWeekly(SaveWeeklyHoursRequest $request)
    {
        $subject = $this->subject($request->input('employee_id'));

        $this->writer->saveWeeklyHours($subject, $request->validated()['week'], $this->me());

        return $this->done($subject, 'Weekly hours saved.');
    }

    public function saveDay(SaveDayOverrideRequest $request)
    {
        $subject = $this->subject($request->input('employee_id'));
        $data = $request->validated();

        try {
            $this->writer->setDayOverride(
                $subject,
                $data['date'],
                $data['action'],
                $data,
                $this->me()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('portal_error', $e->getMessage());
        }

        $when = Carbon::parse($data['date'])->format('D j M');

        return $this->done($subject, match ($data['action']) {
            ScheduleForm::DAY_OFF => $when.' marked off.',
            ScheduleForm::DAY_CUSTOM => $when.' set to custom hours.',
            default => $when.' back to normal.',
        });
    }

    // ---------- the shop ----------

    public function settings()
    {
        $this->authoriseShop();

        return view('portal.settings', [
            'fields' => ScheduleForm::settingFields(),
            'values' => $this->shop->formValues(),
            'week' => $this->shop->weekForForm(),
            'closures' => $this->shop->closures(),
            'conflicts' => $this->conflicts->forShop(),
        ]);
    }

    public function saveSettings(SaveShopSettingsRequest $request)
    {
        $this->writer->saveShopSettings($request->validated(), $this->me());

        return back()->with('portal_status', 'Booking settings saved.');
    }

    public function addClosure(AddClosureRequest $request)
    {
        $closure = $this->writer->addClosure($request->validated(), $this->me());

        return back()->with(
            'portal_status',
            'Shop closed on '.Carbon::parse($closure->date)->format('D j M').'.'
        );
    }

    public function removeClosure(ShopClosure $closure)
    {
        $when = Carbon::parse($closure->date)->format('D j M');

        $this->writer->removeClosure($closure, $this->me());

        return back()->with('portal_status', $when.' is a normal day again.');
    }

    // ---------- handing out an unassigned booking ----------

    public function assign(Request $request, Booking $booking)
    {
        $data = $request->validate(['barber_id' => ['nullable', 'integer']]);

        $barberId = ($data['barber_id'] ?? '') === '' ? null : (int) $data['barber_id'];

        try {
            $this->writer->assignBooking($booking, $barberId, $this->me());
        } catch (SlotUnavailableException $e) {
            return back()->with('portal_error', $e->getMessage());
        }

        return back()->with('portal_status', $barberId === null
            ? 'Booking set back to any available barber.'
            : 'Booking given to '.($booking->fresh()->barber->first_name ?? 'that barber').'.');
    }

    // ---------- plumbing ----------

    private function me(): ?Employee
    {
        return Auth::guard('employee')->user();
    }

    /**
     * Whose schedule this request is about.
     *
     * No id, or your own, is you. Anything else goes through the policy —
     * and a row that does not exist is refused exactly as a colleague's is,
     * so a barber walking the ids learns nothing from the difference between
     * 403 and 404.
     */
    private function subject(mixed $employeeId): Employee
    {
        $me = $this->me();

        if ($employeeId === null || $employeeId === '' || (int) $employeeId === (int) $me?->getKey()) {
            abort_unless($me, 403);

            return $me;
        }

        $subject = Employee::find((int) $employeeId);

        abort_unless($subject && $this->policy->manage($me, $subject), 403);

        return $subject;
    }

    private function authoriseShop(): void
    {
        abort_unless($this->policy->manageShop($this->me()), 403);
    }

    /**
     * Back where they came from, with a word about what happened.
     *
     * back() rather than a named route on purpose: the editor is reachable
     * from Profile, from its own screen and from All Bookings, in two mounts,
     * and a redirect of its own would land a manager somewhere other than the
     * list they were working through.
     */
    private function done(Employee $subject, string $message)
    {
        $whose = (int) $subject->getKey() === (int) $this->me()?->getKey()
            ? ''
            : ' for '.$subject->first_name;

        return back()->with('portal_status', rtrim($message, '.').$whose.'.');
    }
}
