<?php

namespace App\Http\Resources;

use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Данные формы, которые видит посетитель: без служебных настроек владельца.
 *
 * @mixin Form
 */
class PublicFormResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'companyTitle' => $this->company_title,
            'title' => $this->title,
            'description' => $this->description,
            'descriptionBelowForm' => $this->description_below_form,
            'avatarImageId' => $this->avatar_image_id,
            'coverEnabled' => $this->cover_enabled,
            'coverImageId' => $this->cover_image_id,
            'theme' => $this->theme,
            'buttonText' => $this->button_text,
            'successTitle' => $this->success_title,
            'successMessage' => $this->success_message,
            'successUrl' => $this->success_url,
            'privacyEnabled' => $this->privacy_enabled,
            'privacyUrl' => $this->privacy_url,
            'yandexMetrikaId' => $this->yandex_metrika_id,
            'vkPixelId' => $this->vk_pixel_id,
            'avitoPixelId' => $this->avito_pixel_id,
            'blocks' => FormBlockResource::collection($this->blocks),
        ];
    }
}
