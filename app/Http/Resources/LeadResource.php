<?php

namespace App\Http\Resources;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Lead
 */
class LeadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'answers' => $this->answers,
            'source' => $this->source,
            'utm' => [
                'source' => $this->utm_source,
                'medium' => $this->utm_medium,
                'campaign' => $this->utm_campaign,
                'content' => $this->utm_content,
                'term' => $this->utm_term,
            ],
            'max' => $this->max_user_id === null ? null : [
                'userId' => $this->max_user_id,
                'chatId' => $this->max_chat_id,
                'name' => $this->max_name,
                'username' => $this->max_username,
            ],
            'referrer' => $this->referrer,
            'pageUrl' => $this->page_url,
            'ip' => $this->ip,
            'platform' => $this->platform,
            'os' => $this->os,
            'browser' => $this->browser,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'createdAt' => $this->created_at,
            'completedAt' => $this->completed_at,
            'missedAt' => $this->missed_at,
        ];
    }
}
