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

    #[Test]
    #[TestDox('Cadastra, consulta e edita nascimento e endereço em campos próprios')]
    public function salvaNascimentoEEndereco(): void
    {
        $this->login();
        $address = [
            'street' => 'Rua Exemplo',
            'number' => '100A',
            'complement' => 'Apartamento 103',
            'neighborhood' => 'Centro',
            'postal_code' => '01234-567',
            'city' => 'Porto Alegre',
            'state' => 'RS',
        ];
        $data = [...$this->parametros(), 'birth_date' => '1996-07-14', ...$address];

        $response = $this->postJson(route('patient.store'), $data)
            ->assertCreated()
            ->assertJsonPath('data.birth_date', $data['birth_date']);
        foreach ($address as $field => $value) {
            $response->assertJsonPath('data.'.$field, $field === 'postal_code' ? '01234567' : $value);
        }
        $uuid = $response->json('data.uuid');

        $show = $this->getJson(route('patient.show', ['patient' => $uuid]))
            ->assertOk()
            ->assertJsonPath('data.birth_date', $data['birth_date']);
        foreach ($address as $field => $value) {
            $show->assertJsonPath('data.'.$field, $field === 'postal_code' ? '01234567' : $value);
        }

        $this->putJson(route('patient.update'), [...$data, 'uuid' => $uuid, 'birth_date' => '1995-03-01', 'street' => 'Nova rua', 'number' => 'S/N'])
            ->assertOk()
            ->assertJsonPath('data.birth_date', '1995-03-01')
            ->assertJsonPath('data.street', 'Nova rua')
            ->assertJsonPath('data.number', 'S/N');

        $patient = Patient::where('uuid', $uuid)->firstOrFail();
        $this->assertSame('1995-03-01', $patient->birth_date->format('Y-m-d'));
        $this->assertSame('Nova rua', $patient->street);
        $this->assertSame('S/N', $patient->number);
        $this->assertSame('01234567', $patient->postal_code);

        $emptyAddress = array_fill_keys(array_keys($address), '');
        $cleared = $this->putJson(route('patient.update'), [...$data, 'uuid' => $uuid, 'birth_date' => '', ...$emptyAddress])
            ->assertOk()
            ->assertJsonPath('data.birth_date', null);
        $this->assertNull($patient->fresh()->birth_date);
        foreach ($emptyAddress as $field => $value) {
            $cleared->assertJsonPath('data.'.$field, null);
            $this->assertNull($patient->fresh()->getAttribute($field));
        }
    }

    #[Test]
    #[TestDox('Nascimento e endereço continuam opcionais')]
    public function permiteSemNascimentoEEndereco(): void
    {
        $this->login();
        $response = $this->postJson(route('patient.store'), $this->parametros())
            ->assertCreated()
            ->assertJsonPath('data.birth_date', null);
        foreach (['street', 'number', 'complement', 'neighborhood', 'postal_code', 'city', 'state'] as $field) {
            $response->assertJsonPath('data.'.$field, null);
        }
    }

    #[Test]
    #[TestDox('Rejeita data de nascimento e endereço inválidos')]
    #[DataProvider('nascimentoEnderecoInvalidos')]
    public function validaNascimentoEEndereco(string $field, mixed $value): void
    {
        $this->login();
        $this->postJson(route('patient.store'), [...$this->parametros(), $field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public static function nascimentoEnderecoInvalidos(): array
    {
        return [
            'data inexistente' => ['birth_date', '2000-02-30'],
            'formato inválido' => ['birth_date', '14/07/1996'],
            'data futura' => ['birth_date', '2999-01-01'],
            'logradouro longo' => ['street', str_repeat('a', 256)],
            'logradouro inválido' => ['street', ['rua' => 'Exemplo']],
            'número longo' => ['number', str_repeat('1', 21)],
            'complemento longo' => ['complement', str_repeat('a', 256)],
            'bairro longo' => ['neighborhood', str_repeat('a', 101)],
            'cidade longa' => ['city', str_repeat('a', 101)],
            'CEP curto' => ['postal_code', '1234567'],
            'CEP longo' => ['postal_code', '123456789'],
            'CEP com letras' => ['postal_code', '01234-ABC'],
            'UF inexistente' => ['state', 'XX'],
            'UF por extenso' => ['state', 'Rio Grande do Sul'],
        ];
    }
}
