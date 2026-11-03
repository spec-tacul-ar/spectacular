<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CriterionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->sqid,
            'name' => $this->name,
            'is_complete' => $this->is_complete,
            'requirement_id' => $this->requirement_sqid,
            'weight' => $this->weight,
        ];
    }
}
