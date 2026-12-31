<?php

declare(strict_types=1);

namespace App\Http\Resources\ActivityLog;

use App\Models\ReceiptReassignment;
use App\Models\User;
use App\Services\ReceiptReassignmentService;
use DateTimeZone;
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
        $authentication = AuthenticationAuditProjection::project($activity);
        $access = $authentication ?? AccessAdministrationProjection::project($activity);

        return [
            'id' => $this->id ?? null,
            'log_name' => $this->log_name ?? null,
            'description' => $access['description'] ?? ActivityLogProjection::projectDescription($description, $event),
            ...($access === null ? [] : ['access_context' => $access['context']]),
            ...($authentication === null ? [] : ['access_actor' => $authentication['actor']]),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $this->subject_id ?? null,
            'properties' => [
                ...ActivityLogProjection::projectProperties($this->properties ?? null),
                ...$this->timezoneProperties($activity),
                ...$this->receiptReassignmentProperties($activity, $request->user()),
            ],
            'text_change_fields' => ActivityLogProjection::projectTextChangeFields($rawSubjectType, $event, $this->properties ?? null),
            'causer' => $this->whenLoaded('causer', fn (Model $causer): array => [
                'id' => $causer->getAttribute('id'),
                'full_name' => $this->hidesSelfRename($activity, $rawSubjectType, $event, $description)
                    ? null
                    : $causer->getAttribute('full_name'),
            ]),
            'created_at' => $activity->created_at?->toISOString(),
            'created_at_display' => $createdAt,
        ];
    }

    /** @return array<string, string> */
    private function timezoneProperties(Activity $activity): array
    {
        if ($activity->log_name !== 'business_timezone' || $activity->event !== 'updated') {
            return [];
        }

        $properties = [];
        $zones = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
        foreach (['old_timezone', 'new_timezone'] as $field) {
            $value = data_get($activity->properties, $field);
            if (is_string($value) && in_array($value, $zones, true)) {
                $properties[$field] = $value;
            }
        }

        $instant = data_get($activity->properties, 'effective_at');
        if (is_string($instant) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z\z/', $instant) === 1) {
            $properties['effective_at'] = $instant;
        }

        return $properties;
    }

    /** @return array<string, int> */
    private function receiptReassignmentProperties(Activity $activity, ?User $actor): array
    {
        if ($actor === null || $activity->log_name !== 'sales_receipt_correction' || $activity->event !== 'created'
            || $activity->subject_type !== (new ReceiptReassignment)->getMorphClass() || $activity->subject_id === null) {
            return [];
        }

        return app(ReceiptReassignmentService::class)->auditReferences($actor, (int) $activity->subject_id);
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
