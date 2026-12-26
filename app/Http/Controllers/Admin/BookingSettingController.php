<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Schedule\AddClosureRequest;
use App\Http\Requests\Schedule\SaveShopSettingsRequest;
use App\Models\ShopClosure;
use App\Services\ScheduleConflicts;
use App\Services\ScheduleWriter;
use App\Services\ShopSettings;
use App\Support\ScheduleForm;
use Carbon\Carbon;

/**
 * Booking & Hours, in the dashboard.
 *
 * THE SAME SCREEN AS THE PORTAL'S Settings, in Bootstrap instead of the
 * portal's own stylesheet. Same fields (App\Support\ScheduleForm), same
 * validation (the shared form request), same write (App\Services\
 * ScheduleWriter), same row. The two cannot drift into offering different
 * settings or accepting different values, because neither of them knows what
 * the settings are — they loop over one array and post it to one validator.
 *
 * Kept apart from the big website SettingController for the same reason
 * PosSettingController is: one form per subject, so two of them cannot
 * clobber each other's fields on save.
 */
class BookingSettingController extends Controller
{
    public function __construct(
        private readonly ShopSettings $shop,
        private readonly ScheduleWriter $writer,
        private readonly ScheduleConflicts $conflicts,
    ) {}

    public function index()
    {
        return view('admin.booking_settings.index', [
            'fields' => ScheduleForm::settingFields(),
            'values' => $this->shop->formValues(),
            'week' => $this->shop->weekForForm(),
            'order' => ScheduleForm::WEEK_ORDER,
            'closures' => $this->shop->closures(),
            'conflicts' => $this->conflicts->forShop(),
        ]);
    }

    public function update(SaveShopSettingsRequest $request)
    {
        $this->writer->saveShopSettings($request->validated(), auth('admin')->user());

        return back()->with('success', 'Booking settings saved.');
    }

    public function storeClosure(AddClosureRequest $request)
    {
        $closure = $this->writer->addClosure($request->validated(), auth('admin')->user());

        return back()->with(
            'success',
            'Shop closed on '.Carbon::parse($closure->date)->format('D j M').'.'
        );
    }

    public function destroyClosure(ShopClosure $closure)
    {
        $when = Carbon::parse($closure->date)->format('D j M');

        $this->writer->removeClosure($closure, auth('admin')->user());

        return back()->with('success', $when.' is a normal day again.');
    }
}
