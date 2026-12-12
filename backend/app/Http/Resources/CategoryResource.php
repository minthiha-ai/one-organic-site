<?php

namespace App\Http\Resources;

use App\Http\Resources\Concerns\TranslatesText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    use TranslatesText;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->text($request, 'name'),
            'slug' => $this->slug,
            'description' => $this->text($request, 'description'),
        ];
    }
}
