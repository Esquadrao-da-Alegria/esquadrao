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

    public function test_restauracao_aplica_as_fotos_somente_aos_cadastros_sem_foto_nos_enderecos_informados(): void
    {
        $hgsm = $this->criarHospital([
            'nome'     => 'Hospital Geral de Santa Maria (HGSM)',
            'endereco' => "R. Mal. Hermes, 190 - Passo D'areia, Santa Maria - RS",
        ]);
        $unimed = $this->criarHospital([
            'nome'     => 'Unimed',
            'endereco' => 'R. Venâncio Aires, 1078 - Centro, Santa Maria - RS',
        ]);
        $outraUnimed = $this->criarHospital(['nome' => 'Unimed']);
        $restauracao = require database_path('migrations/2026_12_11_000000_restaurar_fotos_de_hospitais_de_santa_maria.php');

        $restauracao->up();

        $this->assertSame('/assets/images/hospital-geral-santa-maria.png', $hgsm->fresh()->url_foto);
        $this->assertSame('/assets/images/unimed_24h.png', $unimed->fresh()->url_foto);
        $this->assertNull($outraUnimed->fresh()->url_foto);

        $unimed->update(['url_foto' => '/storage/imagens/hospitais/foto-atualizada.png']);
        $restauracao->up();

        $this->assertSame('/storage/imagens/hospitais/foto-atualizada.png', $unimed->fresh()->url_foto);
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
