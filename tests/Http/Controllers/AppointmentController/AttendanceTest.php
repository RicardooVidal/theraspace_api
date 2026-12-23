<?php

namespace Tests\Http\Controllers\AppointmentController;

use App\Domains\Appointment\Entities\Appointment;
use App\Domains\Patient\Entities\Patient;
use App\Enums\PresenceEnum;
use App\Services\GoogleCalendarService;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    #[Test]
    #[TestDox('Atualiza a presença preservando pagamento e os demais dados da consulta')]
    #[DataProvider('transicoes')]
    public function atualizaPresenca(string $original, bool $attended, string $expected, ?bool $paid = null): void
    {
        $this->login();
        $this->mock(GoogleCalendarService::class)->shouldNotReceive('createMeeting', 'updateMeeting', 'deleteMeeting');
        $appointment = Appointment::factory()->withPatient()->create([
            'presence' => $original,
            'date' => now()->subDays(3)->startOfSecond(),
            'value' => 125.50,
            'notes' => 'Observações preservadas',
            'google_event_id' => 'evento-original',
            'google_meet_url' => 'https://meet.google.com/exemplo',
        ]);
        $before = $appointment->getRawOriginal();
        $medicalRecord = $appointment->patient->medicalRecord()->create(['record' => '<p>Prontuário preservado</p>']);
        $originalRecord = $medicalRecord->fresh()->getRawOriginal();
        $url = route('appointment.attendance', ['uuid' => $appointment->uuid]);
        $payload = ['attended' => $attended];
        if ($attended) {
            $payload['paid'] = $paid ?? in_array($original, ['present', 'pending_received'], true);
        }

        // Repetir a mesma intenção não deve alternar o estado nem perder pagamento.
        for ($i = 0; $i < 2; $i++) {
            $this->patchJson($url, $payload)
                ->assertOk()->assertJsonPath('data.presence', $expected);
        }
        $appointment->refresh();
        $this->assertSame($expected, $appointment->presence->value);
        foreach (['date', 'value', 'notes', 'patient_id', 'google_event_id', 'google_meet_url'] as $field) {
            $this->assertSame($before[$field], $appointment->getRawOriginal($field));
        }
        $this->assertSame($originalRecord, $medicalRecord->fresh()->getRawOriginal());
    }

    public static function transicoes(): array
    {
        return [
            'pendente sem pagamento compareceu' => ['pending', true, 'present_to_receive'],
            'pago antecipado compareceu' => ['pending_received', true, 'present'],
            'presente pago permanece' => ['present', true, 'present'],
            'presente a receber permanece' => ['present_to_receive', true, 'present_to_receive'],
            'ausente corrigido para presente' => ['absent', true, 'present_to_receive'],
            'desmarca presença paga' => ['present', false, 'pending_received'],
            'desmarca presença a receber' => ['present_to_receive', false, 'pending'],
            'pendente pago permanece' => ['pending_received', false, 'pending_received'],
            'pendente permanece' => ['pending', false, 'pending'],
            'confirma recebimento ao marcar pendente' => ['pending', true, 'present', true],
            'corrige pagamento antecipado na confirmação' => ['pending_received', true, 'present_to_receive', false],
        ];
    }

    #[Test]
    #[TestDox('Exige autenticação para confirmar presença')]
    public function exigeAutenticacao(): void
    {
        $appointment = Appointment::factory()->withPatient()->create(['presence' => 'pending_received']);
        $this->patchJson(route('appointment.attendance', ['uuid' => $appointment->uuid]), ['attended' => true])
            ->assertUnauthorized();
        $this->assertSame('pending_received', $appointment->fresh()->presence->value);
    }

    #[Test]
    #[TestDox('Valida a opção de presença antes de alterar a consulta')]
    public function validaPresenca(): void
    {
        $this->login();
        $appointment = Appointment::factory()->withPatient()->create(['presence' => 'pending_received']);
        $url = route('appointment.attendance', ['uuid' => $appointment->uuid]);
        $this->patchJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('attended');
        $this->patchJson($url, ['attended' => 'inválido'])->assertUnprocessable()->assertJsonValidationErrors('attended');
        $this->patchJson($url, ['attended' => true])->assertUnprocessable()->assertJsonValidationErrors('paid');
        $this->patchJson($url, ['attended' => true, 'paid' => null])->assertUnprocessable()->assertJsonValidationErrors('paid');
        $this->patchJson($url, ['attended' => true, 'paid' => 'inválido'])->assertUnprocessable()->assertJsonValidationErrors('paid');
        $this->assertSame('pending_received', $appointment->fresh()->presence->value);
    }

    #[Test]
    #[TestDox('Retorna 404 para consulta inexistente ou excluída')]
    public function consultaInexistente(): void
    {
        $this->login();
        $this->patchJson(route('appointment.attendance', ['uuid' => Str::uuid()->toString()]), ['attended' => true, 'paid' => false])
            ->assertNotFound();
        $appointment = Appointment::factory()->withPatient()->create();
        $appointment->delete();
        $this->patchJson(route('appointment.attendance', ['uuid' => $appointment->uuid]), ['attended' => true, 'paid' => false])
            ->assertNotFound();
    }

    #[Test]
    #[TestDox('Permite cadastrar consulta paga antecipadamente')]
    public function cadastraPendenteRecebido(): void
    {
        $this->login();
        $patient = Patient::factory()->create(['active' => true]);
        $this->postJson(route('appointment.store'), [
            'patient' => ['uuid' => $patient->uuid],
            'date' => now()->addDay()->toDateTimeString(),
            'presence' => 'pending_received',
            'value' => 50.00,
        ])->assertCreated()->assertJsonPath('data.presence', 'pending_received');
    }

    #[Test]
    #[TestDox('Migration amplia a restrição existente sem reclassificar pagamentos')]
    public function migrationPreservaConsultas(): void
    {
        $migration = require database_path('migrations/tenant/2026_12_18_000003_add_pending_received_to_appointments_presence.php');
        $appointment = Appointment::factory()->withPatient()->create(['presence' => PresenceEnum::PRESENT]);
        $migration->down();
        $migration->up();
        $this->assertSame(PresenceEnum::PRESENT, $appointment->fresh()->presence);
        $pending = Appointment::factory()->withPatient()->create(['presence' => PresenceEnum::PENDING_RECEIVED]);
        $this->assertSame(PresenceEnum::PENDING_RECEIVED, $pending->fresh()->presence);

        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
