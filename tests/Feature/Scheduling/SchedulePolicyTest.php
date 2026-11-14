<?php

namespace Tests\Feature\Scheduling;

use App\Models\Admin;
use App\Models\Employee;
use App\Models\EmployeeDayOverride;
use App\Policies\SchedulePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * One rule, asserted once, for the three screens that will enforce it.
 *
 * The dangerous case is the barber: they own a real write path to a real
 * table, and the only thing between them and a colleague's calendar is the
 * id in the request. These tests are about that id.
 */
class SchedulePolicyTest extends TestCase
{
    use RefreshDatabase;

    private SchedulePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new SchedulePolicy();
    }

    private function barber(): Employee
    {
        return Employee::factory()->create();
    }

    private function manager(): Employee
    {
        return Employee::factory()->manager()->create();
    }

    private function admin(): Admin
    {
        return new Admin(['name' => 'Owner']);
    }

    // ---------- a barber ----------

    public function test_a_barber_manages_their_own_schedule(): void
    {
        $barber = $this->barber();

        $this->assertTrue($this->policy->manage($barber, $barber));
        $this->assertTrue($this->policy->view($barber, $barber));
    }

    /** The whole point of the class. */
    public function test_a_barber_cannot_touch_anybody_elses(): void
    {
        $barber = $this->barber();
        $colleague = $this->barber();

        $this->assertFalse($this->policy->manage($barber, $colleague),
            'A barber can edit a colleague\'s hours.');
        $this->assertFalse($this->policy->view($barber, $colleague),
            'A barber can read a colleague\'s days off.');
    }

    public function test_a_barber_cannot_touch_the_shop(): void
    {
        $barber = $this->barber();

        $this->assertFalse($this->policy->manageShop($barber));
        $this->assertFalse($this->policy->assignBookings($barber));
    }

    /**
     * Two unsaved models have the same key — null — and a comparison that
     * did not notice would hand one anonymous barber another's calendar.
     */
    public function test_two_barbers_with_no_id_are_not_the_same_barber(): void
    {
        $this->assertFalse($this->policy->manage(new Employee(), new Employee()));
    }

    // ---------- a manager ----------

    public function test_a_manager_manages_everybody(): void
    {
        $manager = $this->manager();
        $barber = $this->barber();

        $this->assertTrue($this->policy->manage($manager, $barber));
        $this->assertTrue($this->policy->manage($manager, $manager));
        $this->assertTrue($this->policy->view($manager, $barber));
    }

    public function test_a_manager_owns_the_shop_settings(): void
    {
        $manager = $this->manager();

        $this->assertTrue($this->policy->manageShop($manager));
        $this->assertTrue($this->policy->assignBookings($manager));
    }

    // ---------- the dashboard ----------

    public function test_an_admin_is_a_manager_everywhere(): void
    {
        $admin = $this->admin();
        $barber = $this->barber();

        $this->assertTrue($this->policy->manage($admin, $barber));
        $this->assertTrue($this->policy->manageShop($admin));
        $this->assertTrue($this->policy->assignBookings($admin));
    }

    // ---------- nobody ----------

    public function test_nobody_is_allowed_nothing(): void
    {
        $barber = $this->barber();

        $this->assertFalse($this->policy->manage(null, $barber));
        $this->assertFalse($this->policy->view(null, $barber));
        $this->assertFalse($this->policy->manageShop(null));
        $this->assertFalse($this->policy->assignBookings(null));
    }

    // ---------- who wrote it ----------

    public function test_a_write_is_stamped_with_the_kind_of_author(): void
    {
        $this->assertSame(EmployeeDayOverride::BY_EMPLOYEE, $this->policy->authorType($this->barber()));
        $this->assertSame(EmployeeDayOverride::BY_EMPLOYEE, $this->policy->authorType($this->manager()));
        $this->assertSame(EmployeeDayOverride::BY_ADMIN, $this->policy->authorType($this->admin()));
        $this->assertNull($this->policy->authorType(null));
    }

    /**
     * And the label those stamps become, which is what a barber reads when
     * they find a Tuesday marked off that they did not mark.
     */
    public function test_the_set_by_label_names_who_did_it(): void
    {
        $barber = $this->barber();
        $manager = $this->manager();

        $override = EmployeeDayOverride::create([
            'employee_id' => $barber->id,
            'date' => '2026-11-18',
            'status' => EmployeeDayOverride::STATUS_OFF,
            'set_by_type' => EmployeeDayOverride::BY_EMPLOYEE,
            'set_by_id' => $manager->id,
        ]);

        $this->assertStringContainsString('Set by '.$manager->name, $override->fresh()->set_by_label);

        $unstamped = EmployeeDayOverride::create([
            'employee_id' => $barber->id,
            'date' => '2026-11-19',
            'status' => EmployeeDayOverride::STATUS_OFF,
        ]);

        $this->assertNull($unstamped->set_by_label);
    }
}
