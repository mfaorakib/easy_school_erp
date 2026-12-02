<?php

namespace Modules\Fees\Tests\Support;

use Modules\AcademicCore\Models\Student;
use Modules\AcademicCore\Services\StudentAdmissionService;
use Modules\Fees\Models\FeeAssignment;
use Modules\Fees\Models\FeeDiscount;
use Modules\Fees\Models\FeeGroup;
use Modules\Fees\Models\FeeMaster;
use Modules\Fees\Models\FeePayment;
use Modules\Fees\Models\FeePaymentIntent;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\StipendAward;
use Modules\Fees\Models\StipendProgram;
use Modules\Fees\Models\StudentFine;
use Modules\Fees\Services\FeeService;
use Modules\Fees\Services\StipendService;
use Modules\Fees\Services\StudentFineService;
use Modules\Settings\Models\PaymentMethod;

/** Builders shared by the Fees tests (real rows through the real services, no seeders). */
trait FeesFixtures
{
    protected function student(string $name = 'Payer'): Student
    {
        return app(StudentAdmissionService::class)->admit(['first_name' => $name] + $this->classAndSection());
    }

    protected function master(float $amount = 1000, array $over = []): FeeMaster
    {
        static $n = 0;
        $n++;

        return FeeMaster::create($over + [
            'fee_group_id' => FeeGroup::create(['name' => 'Group '.$n, 'is_active' => true])->id,
            'fee_type_id' => FeeType::create(['name' => 'Type '.$n, 'is_active' => true])->id,
            'class_id' => $this->classAndSection()['class_id'],
            'amount' => $amount,
            'fine_type' => 'none',
        ]);
    }

    protected function assignment(float $amount = 1000, ?Student $student = null): FeeAssignment
    {
        return app(FeeService::class)->assignToStudent($this->master($amount), ($student ?? $this->student())->id);
    }

    /** @param array<string,mixed> $over */
    protected function pay(FeeAssignment $a, float $amount = 400, array $over = []): FeePayment
    {
        return app(FeeService::class)->collect($a, $over + ['amount' => $amount, 'method' => 'Cash', 'paid_on' => date('Y-m-d')]);
    }

    protected function discount(array $over = []): FeeDiscount
    {
        return FeeDiscount::create($over + ['name' => 'Sibling', 'amount_type' => 'percentage', 'amount' => 10, 'is_active' => true]);
    }

    protected function intent(FeeAssignment $a, float $amount = 100, string $method = 'Cash'): FeePaymentIntent
    {
        $pm = PaymentMethod::firstOrCreate(['name' => $method], ['driver' => 'manual', 'is_active' => true]);

        return FeePaymentIntent::create([
            'token' => strtoupper(substr(md5((string) microtime(true).random_int(1, 99999)), 0, 16)),
            'fee_assignment_id' => $a->id, 'payment_method_id' => $pm->id, 'amount' => $amount,
            'status' => 'pending',
        ]);
    }

    protected function fine(?Student $student = null, float $amount = 50): StudentFine
    {
        return app(StudentFineService::class)->impose($student ?? $this->student(), 'Late to class', $amount);
    }

    protected function program(array $over = []): StipendProgram
    {
        return StipendProgram::create($over + ['name' => 'Upobritti', 'source' => 'government', 'default_amount' => 300, 'is_active' => true]);
    }

    protected function award(?StipendProgram $p = null, ?Student $s = null): StipendAward
    {
        return app(StipendService::class)->award($p ?? $this->program(), ($s ?? $this->student())->id);
    }
}
