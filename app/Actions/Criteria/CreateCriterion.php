<?php

namespace App\Actions\Criteria;

use App\Models\Criterion;
use App\Models\Requirement;
use App\Rules\Authorised;
use Lorisleiva\Actions\Concerns\AsAction;

class CreateCriterion
{
    use AsAction;

    public function rules(): array
    {
        return [
            'requirement_id' => ['required', 'integer', new Authorised('update', Requirement::class)],
            'name' => ['required', 'string', 'max:250'],
            'is_complete' => ['sometimes', 'required', 'boolean'],
        ];
    }

    public function handle(array $validated): Criterion
    {
        $requirement = Requirement::withMax('criteria', 'weight')->findOrFail($validated['requirement_id']);
        $validated['weight'] = min(250, ($requirement->criteria_max_weight ?? -1) + 1);

        return Criterion::createOrFail($validated);
    }
}
