<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\Factory;

class AcademicYearFactory extends Factory
{
    protected $model = AcademicYear::class;

    public function definition(): array
    {
        $start = fake()->unique()->numberBetween(2020, 2035);

        return [
            'label' => $start.'-'.($start + 1),
            'start_date' => Carbon::createFromDate($start, 9, 1)->toDateString(),
            'end_date' => Carbon::createFromDate($start + 1, 6, 30)->toDateString(),
            'is_current' => false,
        ];
    }
}
