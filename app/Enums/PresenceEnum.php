<?php

namespace App\Enums;

use App\Attributes\Description;
use App\Traits\WithDescription;

enum PresenceEnum: string
{
    use WithDescription;

    #[Description('Pendente')]
    case PENDING = 'pending';

    #[Description('Pendente - recebido')]
    case PENDING_RECEIVED = 'pending_received';

    #[Description('Presente - recebido')]
    case PRESENT = 'present';

    #[Description('Presente - A receber')]
    case PRESENT_TO_RECEIVE = 'present_to_receive';

    #[Description('Ausente')]
    case ABSENT = 'absent';

    public static function presentStatuses(): array
    {
        return [
            self::PRESENT,
            self::PRESENT_TO_RECEIVE,
        ];
    }

    public static function pendingStatuses(): array
    {
        return [self::PENDING, self::PENDING_RECEIVED];
    }

    public function withAttendance(bool $attended, ?bool $paid = null): self
    {
        $received = in_array($this, [self::PRESENT, self::PENDING_RECEIVED], true);

        return $attended
            ? (($paid ?? $received) ? self::PRESENT : self::PRESENT_TO_RECEIVE)
            : ($received ? self::PENDING_RECEIVED : self::PENDING);
    }

    public static function statusForCreateNewAppointmentAutomatically(): array
    {
        return [
            self::PRESENT,
            self::PRESENT_TO_RECEIVE,
            self::ABSENT,
        ];
    }
}
