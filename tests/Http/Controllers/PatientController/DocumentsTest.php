<?php

namespace Tests\Http\Controllers\PatientController;

use App\Domains\Appointment\Enums\AppointmentTimeEnum;
use App\Domains\Appointment\Enums\AppointmentTypeEnum;
use App\Domains\Patient\Entities\Patient;
use App\Enums\GenderEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    private function parametros(): array
    {
        return [
            'name' => 'Paciente de teste',
            'phone' => '11999999999',
            'email' => 'paciente@example.com',
            'gender' => GenderEnum::cases()[0]->value,
            'day' => 3,
            'active' => true,
            'create_appointments' => false,
            'notify_appointment' => false,
            'type' => AppointmentTypeEnum::cases()[0]->value,
            'time' => AppointmentTimeEnum::cases()[0]->value,
        ];
    }

    #[Test]
    #[TestDox('Cadastra pacientes sem CPF e preserva o RG como texto')]
    #[DataProvider('documentosOpcionais')]
    public function cadastraComDocumentosOpcionais(array $documentos, ?string $rg): void
    {
        $this->login();

        // Mais de um paciente pode ficar sem CPF.
        for ($i = 0; $i < 2; $i++) {
            $response = $this->postJson(route('patient.store'), [...$this->parametros(), ...$documentos])
                ->assertCreated()
                ->assertJsonPath('data.document', null)
                ->assertJsonPath('data.rg', $rg);

            $patient = Patient::where('uuid', $response->json('data.uuid'))->firstOrFail();
            $this->assertNull($patient->document);
            $this->assertSame($rg, $patient->rg);
        }
    }

    public static function documentosOpcionais(): array
    {
        return [
            'sem documentos' => [[], null],
            'documentos nulos' => [['document' => null, 'rg' => null], null],
            'documentos vazios' => [['document' => '', 'rg' => ''], null],
            'RG com zero e letra' => [['rg' => '01.234.567-X'], '01234567X'],
            'RG com espaços' => [['rg' => '01 234 567-X'], '01234567X'],
        ];
    }

    #[Test]
    #[TestDox('Permite remover o CPF e alterar o RG na edição do paciente')]
    public function atualizaDocumentos(): void
    {
        $this->login();
        $patient = Patient::factory()->create(['rg' => '1234567']);

        $this->putJson(route('patient.update'), [
            ...$this->parametros(),
            'uuid' => $patient->uuid,
            'document' => '',
            'rg' => '00.123.456-X',
        ])->assertOk()
            ->assertJsonPath('data.document', null)
            ->assertJsonPath('data.rg', '00123456X');

        $this->assertNull($patient->fresh()->document);
        $this->assertSame('00123456X', $patient->fresh()->rg);
    }

    #[Test]
    #[TestDox('Rejeita RG acima do tamanho permitido')]
    public function rejeitaRgLongo(): void
    {
        $this->login();

        $this->postJson(route('patient.store'), [
            ...$this->parametros(),
            'rg' => str_repeat('1', 21),
        ])->assertUnprocessable()->assertJsonValidationErrors('rg');
    }
}
