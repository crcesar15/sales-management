<?php

declare(strict_types=1);

namespace App\Http\Resources\ActivityLog;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

final class ActivityLogResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Activity $activity */
        $activity = $this->resource;

        $rawSubjectType = is_string($this->subject_type ?? null) ? $this->subject_type : null;
        $subjectType = $rawSubjectType !== null
            ? class_basename($rawSubjectType)
            : null;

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
            'text_change_fields' => ActivityLogProjection::projectTextChangeFields($rawSubjectType, $event, $this->properties ?? null),
            'causer' => $this->whenLoaded('causer', fn (Model $causer): array => [
                'id' => $causer->getAttribute('id'),
                'full_name' => $this->hidesSelfRename($activity, $rawSubjectType, $event, $description)
                    ? null
                    : $causer->getAttribute('full_name'),
            ]),
            'created_at' => $createdAt,
        ];
    }

    private function hidesSelfRename(Activity $activity, ?string $subjectType, ?string $event, ?string $description): bool
    {
        if ($subjectType !== User::class
            || $activity->causer_type !== User::class
            || $activity->subject_id === null
            || $activity->causer_id === null
            || (string) $activity->subject_id !== (string) $activity->causer_id
            || ($event !== 'updated' && ! ($event === null && $description === 'updated'))) {
            return false;
        }

        $properties = $activity->properties;
        if ($properties instanceof Collection) {
            $properties = $properties->all();
        }
        if (! is_array($properties)) {
            return false;
        }

        // A partial or manual snapshot is not enough for a change marker, but
        // may still contain the name now returned by the live causer relation.
        foreach ([$properties, $properties['old'] ?? null, $properties['attributes'] ?? null] as $bucket) {
            if ($bucket instanceof Collection) {
                $bucket = $bucket->all();
            }
            if (is_array($bucket) && (array_key_exists('first_name', $bucket) || array_key_exists('last_name', $bucket))) {
                return true;
            }
        }

        return false;
    }
}
