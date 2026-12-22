<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RevisionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->data;

        if ($data !== null) {
            $class = Relation::getMorphedModel($this->revisionable_type);

            $data = (new $class())
                ->setRawAttributes($data)
                ->setAppends([])
                ->toObfuscatedArray();
        }

        return [
            'id' => $this->sqid,
            'timestamp' => $this->timestamp->toISOString(),
            'account_id' => $this->account_sqid,
            'is_ai' => $this->is_ai,
            'data' => $data,
        ];
    }
}
