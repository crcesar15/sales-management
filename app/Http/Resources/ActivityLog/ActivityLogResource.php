<?php

declare(strict_types=1);

namespace App\Http\Resources\ActivityLog;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ActivityLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subjectType = isset($this->subject_type)
            ? class_basename($this->subject_type)
            : null;

        if (isset($this->causer)) {
            $causerId = $this->causer->id;
            $causerFullName = $this->causer->full_name;
        } else {
            $causerId = null;
            $causerFullName = null;
        }

        $createdAt = isset($this->created_at)
            ? $this->created_at->format('Y-m-d H:i')
            : null;

        $event = is_string($this->event ?? null) ? $this->event : null;
        $description = is_string($this->description ?? null) ? $this->description : null;

        return [
            'id' => $this->id ?? null,
            'log_name' => $this->log_name ?? null,
            'description' => ActivityLogProjection::projectDescription($description, $event),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $this->subject_id ?? null,
            'properties' => ActivityLogProjection::projectProperties($this->properties ?? null),
            'causer' => $this->whenLoaded('causer', fn (): array => [
                'id' => $causerId,
                'full_name' => $causerFullName,
            ]),
            'created_at' => $createdAt,
        ];
    }
}
