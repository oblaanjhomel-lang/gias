<?php

namespace App\Http\Resources;

use App\Models\IndustryPartner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PartnerDetailService::show(). `id` is the partner's USER id. Contacts, address and interns
 * are left out for students.
 */
class PartnerDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var IndustryPartner $partner */
        $partner = $this->resource['partner'];
        $filled = $this->resource['filled'];

        return [
            'id' => $partner->user_id,
            'company_name' => $partner->company_name,
            'status' => $partner->user->status->value,
            'city' => $partner->city,
            'province' => $partner->province->value,
            'located' => $partner->location !== null,
            'intern_slots' => $partner->intern_slots,
            'filled' => $filled,
            'open' => max($partner->intern_slots - $filled, 0),
            'programs' => $this->resource['programs'],
            $this->mergeWhen($this->resource['full'], fn () => [
                'address' => $partner->address,
                'contact_person' => $partner->contact_person,
                'contact_number' => $partner->contact_number,
                'email' => $partner->user->email,
                'interns' => $this->resource['interns'],
            ]),
        ];
    }
}
