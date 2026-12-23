<?php

namespace App\Domains\Appointment\Repositories;

use App\Data\Appointment\AppointmentData;
use App\Data\Appointment\IndexAppointmentData;
use App\Domains\Appointment\Entities\Appointment;
use App\Domains\Appointment\Entities\Contract;
use App\Domains\Patient\Entities\Patient;
use App\Enums\PresenceEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AppointmentRepository
{
    public function __construct(
        private readonly Appointment $appointment
    ) {}

    public function getByUuid(string $uuid): Appointment
    {
        return $this->appointment
            ->with(['patient:id,uuid,name,time,type'])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    public function getLastByPatient(string $patientUuid, bool $checkForCreate = false): ?Appointment
    {
        return $this->appointment::query()
            ->whereHas('patient', fn(Builder $query) => $query->where('uuid', $patientUuid))
            ->when($checkForCreate, fn (Builder $query) =>
                $query->whereIn('presence', PresenceEnum::statusForCreateNewAppointmentAutomatically())
            )
            ->orderByDesc('id')
            ->first();
    }

    public function getAll(IndexAppointmentData $filters): Collection
    {
        return $this->appointment
            ->with(['patient:id,uuid,name,type,time,document'])
            ->when($filters->uuid, fn($query, $uuid) => $query->where('uuid', $uuid))
            ->when(
                $filters->date,
                fn($query, $date) => $query->whereBetween('date', [
                    $date->startOfDay()->toDateTimeString(),
                    $date->endOfDay()->toDateTimeString(),
                ]))
            ->when($filters->type, fn($query, $type) => $query->where('type', $type->value))
            ->when($filters->time, fn($query, $time) => $query->where('time', $time->value))
            ->when(
                $filters->patientUuid,
                fn(Builder $query, $patientUuid) =>
                $query->whereHas('patient', fn ($q) => $q->where('uuid', $patientUuid))
            )
            ->orderByDesc('date')
            ->get()
            ->makeHidden('patient_id');
    }

    public function create(AppointmentData $appointmentData): Appointment
    {
        $appointment = $this->appointment->make($appointmentData->toArray());

        $patient = Patient::query()
            ->where('uuid', $appointmentData->patient->uuid)
            ->firstOrFail();

        $appointment->patient()->associate($patient);
        $appointment->save();

        return $appointment;
    }

    public function firstOrCreate(array $conditions, AppointmentData $appointmentData): Appointment
    {
        return $this->appointment->newQuery()->where($conditions)->first()
            ?? $this->create($appointmentData);
    }

    public function update(AppointmentData $appointmentData): bool
    {
        return $this->appointment
            ->where('uuid', $appointmentData->uuid)
            ->update($appointmentData->except('appointment','patient')->toArray());
    }

    public function delete(string $uuid): void
    {
        $appointment = $this->appointment->where('uuid', $uuid)->firstOrFail();

        $appointment->delete();
    }

    /**
     * @throws \Throwable
     */
    public function updateAttendance(string $uuid, bool $attended, ?bool $paid = null): Appointment
    {
        return DB::transaction(function () use ($uuid, $attended, $paid) {
            $appointment = $this->appointment->newQuery()
                ->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
            $appointment->presence = $appointment->presence->withAttendance($attended, $paid);
            $appointment->save();

            return $appointment;
        });
    }
}
