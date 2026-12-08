<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SupportCase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportCase */
class CaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'priority' => $this->priority,
            'assignee_user_id' => $this->assignee_user_id,
            'created_by' => $this->created_by,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'events' => $this->whenLoaded('events', fn () => $this->events->map(fn ($event) => [
                'id' => $event->id,
                'type' => $event->type,
                'from_value' => $event->from_value,
                'to_value' => $event->to_value,
                'body' => $event->body,
                'actor_user_id' => $event->actor_user_id,
                'impersonator_id' => $event->impersonator_id,
                'request_id' => $event->request_id,
                'created_at' => $event->created_at,
            ])->values()),
        ];
    }
}
