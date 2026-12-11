<?php

namespace Tests\Feature\Hospital;

use App\Models\Cargo;
use App\Models\Cidade;
use App\Models\Estado;
use App\Models\Hospital;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CadastroTest extends TestCase
{
    use RefreshDatabase;

    public function test_edicao_mostra_e_preserva_a_foto_atual_ao_salvar_observacoes(): void
    {
        $urlFoto = '/storage/imagens/hospitais/foto-atual.png';
        $hospital = $this->criarHospital(['url_foto' => $urlFoto]);
        $usuario = $this->criarAdministrador();

        $this->actingAs($usuario)
            ->get(route('hospitais.edit', $hospital))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Hospital/Edit')
                ->where('hospital.url_foto', $urlFoto));

        $this->post(route('hospitais.update', $hospital), [
            ...$hospital->only(['cidade_id', 'nome', 'cnpj', 'endereco', 'telefone', 'email', 'ativo']),
            '_method'     => 'put',
            'foto'        => null,
            'observacoes' => 'Agendar visitas às terças e quintas.',
        ])
            ->assertRedirect(route('hospitais.index'))
            ->assertSessionHas('mensagem_sucesso');

        $this->assertDatabaseHas('hospitais', [
            'id'          => $hospital->id,
            'url_foto'    => $urlFoto,
            'observacoes' => 'Agendar visitas às terças e quintas.',
        ]);
    }

    public function test_edicao_substitui_a_foto_quando_recebe_uma_nova_imagem(): void
    {
        $storage = Storage::fake('public');
        $urlAnterior = '/storage/imagens/hospitais/foto-atual.png';
        $hospital = $this->criarHospital(['url_foto' => $urlAnterior]);
        $usuario = $this->criarAdministrador();
        $foto = UploadedFile::fake()->image('nova.png');

        $this->actingAs($usuario)
            ->post(route('hospitais.update', $hospital), [
                ...$hospital->only(['cidade_id', 'nome', 'cnpj', 'endereco', 'telefone', 'email', 'ativo']),
                '_method' => 'put',
                'foto'    => $foto,
            ])
            ->assertRedirect(route('hospitais.index'))
            ->assertSessionHas('mensagem_sucesso');

        $arquivos = $storage->files('imagens/hospitais');
        $this->assertCount(1, $arquivos);

        $urlNova = $storage->url($arquivos[0]);
        $this->assertNotSame($urlAnterior, $urlNova);
        $this->assertSame($urlNova, $hospital->fresh()->url_foto);
    }

    private function criarHospital(array $atributos): Hospital
    {
        $estado = Estado::query()->firstOrCreate(['sigla' => 'RS'], ['nome' => 'RS']);
        $cidade = Cidade::query()->find(4316907);

        if (!$cidade) {
            $cidade = Cidade::forceCreate(['id' => 4316907, 'nome' => 'Santa Maria', 'estado_id' => $estado->id]);
        }

        return Hospital::query()->create([
            'cidade_id' => $cidade->id,
            'nome'      => 'Hospital Teste',
            'cnpj'      => '12345678000190',
            'endereco'  => 'Rua 1',
            'telefone'  => '51999999999',
            'email'     => 'hospital@example.com',
            'ativo'     => true,
            ...$atributos,
        ]);
    }

    private function criarAdministrador(): User
    {
        $cargo = Cargo::query()->firstOrCreate(['slug' => 'administrador'], ['nome' => 'Administrador']);
        $usuario = User::factory()->create(['status' => User::STATUS_ATIVO]);
        $usuario->cargos()->syncWithoutDetaching([$cargo->id]);

        return $usuario;
    }
}
