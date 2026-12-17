<?php

namespace App\Http\Resources;

use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Form
 */
class FormResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status->value,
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
            'submitOnce' => $this->submit_once,
            'privacyEnabled' => $this->privacy_enabled,
            'privacyUrl' => $this->privacy_url,
            'yandexMetrikaId' => $this->yandex_metrika_id,
            'vkPixelId' => $this->vk_pixel_id,
            'avitoPixelId' => $this->avito_pixel_id,
            'notifyOnLead' => $this->notify_on_lead,
            'publicUrl' => route('forms.public', ['form' => $this->id]),
            // Автор формы: админ видит формы всех участников пространства
            'owner' => $this->whenLoaded('user', fn (): array => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email]),
            'isOwn' => $this->user_id === $request->user()?->id,
            'blocks' => FormBlockResource::collection($this->whenLoaded('blocks')),
            'viewsCount' => $this->whenCounted('views'),
            'leadsCount' => $this->whenCounted('completedLeads'),
            'createdAt' => $this->created_at,
            'updatedAt' => $this->updated_at,
        ];
    }
}
