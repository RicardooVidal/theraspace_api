<?php

namespace App\Data\Appointment;

use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Validation\ValidationContext;

class AppointmentAttendanceData extends Data
{
    public function __construct(public bool $attended, public ?bool $paid) {}

    public static function rules(ValidationContext $context): array
    {
        return [
            'attended' => ['required', 'boolean'],
            'paid' => in_array($context->payload['attended'] ?? null, [true, 1, '1'], true)
                ? ['required', 'boolean']
                : ['nullable', 'boolean'],
        ];
    }

    public static function messages(...$args): array
    {
        return [
            'attended.required' => 'Informe se o paciente compareceu.',
            'attended.boolean' => 'A presença deve ser verdadeira ou falsa.',
            'paid.required' => 'Informe se o atendimento foi pago.',
            'paid.boolean' => 'O pagamento deve ser verdadeiro ou falso.',
        ];
    }
}
