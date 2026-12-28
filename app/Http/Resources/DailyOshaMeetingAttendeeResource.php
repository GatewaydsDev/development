<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class DailyOshaMeetingAttendeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'daily_osha_meeting_id' => $this->daily_osha_meeting_id,
            'employee_id' => $this->employee_id,
            'employee_uuid' => $this->employee_uuid ?? null,
            'employee_name' => $this->employee_name,
            'signature_data' => $this->signature_data,
            'has_signature' => (bool) ($this->has_signature ?? ($this->signature_data !== null && $this->signature_data !== '')),
            'signed_at' => $this->timestamp($this->signed_at),
            'created_at' => $this->timestamp($this->created_at),
            'updated_at' => $this->timestamp($this->updated_at),
        ];
    }

    private function timestamp(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->toIso8601String();
    }
}
