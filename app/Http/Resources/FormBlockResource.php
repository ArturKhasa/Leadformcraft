<?php

namespace App\Http\Resources;

use App\Models\FormBlock;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FormBlock
 */
class FormBlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'group' => $this->type->group(),
            'position' => $this->position,
            'data' => $this->data,
        ];
    }
}
