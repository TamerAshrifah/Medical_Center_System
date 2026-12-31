<?php

namespace App\Traits;

/**
 * For API Resources of the records that have a maker (see HasMaker): who the record belongs to,
 * under the key names the API has always used.
 */
trait FormatsMaker
{
    /**
     * @return array<string, int|string> 'doctor_id' + 'doctor_fullname' for a doctor's record,
     *                                   'made_by_admin_id' + 'made_by_admin_fullname' for the medical center's
     */
    protected function makerFields(): array
    {
        [$idKey, $fullnameKey] = $this->isForDoctor()
            ? ['doctor_id', 'doctor_fullname']
            : ['made_by_admin_id', 'made_by_admin_fullname'];

        return [
            $idKey => $this->maker_id,
            $fullnameKey => $this->maker->user->first_name . ' ' . $this->maker->user->last_name,
        ];
    }
}
