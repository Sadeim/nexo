<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Schedule\SaveDayOverrideRequest;
use App\Http\Requests\Schedule\SaveWeeklyHoursRequest;
use App\Models\Employee;
use App\Services\ScheduleBoard;
use App\Services\ScheduleWriter;
use App\Support\ScheduleForm;
use Carbon\Carbon;

/**
 * Employees → Schedule: the fortnight, every barber at once.
 *
 * The owner's version of what a barber sees on their phone, and literally so
 * — the grid is built from the same ScheduleBoard::stripFor() that draws the
 * portal's 14-day strip, and the per-barber editor is the same editorFor()
 * filling the same shared form requests. A cell here and a chip there cannot
 * disagree, because they are one answer rendered twice.
 *
 * The dashboard is reachable only by an account holding the `admin` role (see
 * EnsureAdminRole), and SchedulePolicy says an Admin may manage anyone. The
 * writer asks it anyway on every write: a screen that is only safe because of
 * the middleware in front of it is one route declaration away from not being.
 */
class ScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleBoard $board,
        private readonly ScheduleWriter $writer,
    ) {}

    public function index()
    {
        $barbers = Employee::publicBarbers()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.schedule.index', [
            'grid' => $this->board->gridFor($barbers),
            'barbers' => $barbers,
            'modes' => ScheduleForm::MODES,
        ]);
    }

    /** One barber: their ordinary week, and the fortnight in detail. */
    public function show(Employee $employee)
    {
        return view('admin.schedule.show', array_merge(
            $this->board->editorFor($employee, null),
            ['order' => ScheduleForm::WEEK_ORDER]
        ));
    }

    /**
     * Whose schedule this is.
     *
     * employee_id is nullable in the shared rules because the portal reads an
     * absent one as "mine". There is no "mine" on the admin guard, so a
     * missing or unknown id is a 404 here rather than a guess at who was
     * meant.
     */
    private function subject(mixed $id): Employee
    {
        return Employee::findOrFail((int) $id);
    }

    public function saveWeekly(SaveWeeklyHoursRequest $request)
    {
        $employee = $this->subject($request->input('employee_id'));

        $this->writer->saveWeeklyHours($employee, $request->validated()['week'], auth('admin')->user());

        return back()->with('success', 'Weekly hours saved for '.$employee->first_name.'.');
    }

    public function saveDay(SaveDayOverrideRequest $request)
    {
        $employee = $this->subject($request->input('employee_id'));
        $data = $request->validated();

        try {
            $this->writer->setDayOverride($employee, $data['date'], $data['action'], $data, auth('admin')->user());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['start_time' => $e->getMessage()]);
        }

        $when = Carbon::parse($data['date'])->format('D j M');

        return back()->with('success', match ($data['action']) {
            ScheduleForm::DAY_OFF => $employee->first_name.' is off on '.$when.'.',
            ScheduleForm::DAY_CUSTOM => $employee->first_name.' has custom hours on '.$when.'.',
            default => $when.' is back to normal for '.$employee->first_name.'.',
        });
    }
}
