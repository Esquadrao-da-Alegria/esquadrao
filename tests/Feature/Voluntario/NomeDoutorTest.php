<?php

namespace Tests\Feature\Voluntario;

use App\Models\Cargo;
use App\Models\User;
use App\Models\Voluntario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NomeDoutorTest extends TestCase
{
    use RefreshDatabase;

    private Cargo $cargoArtista;

    private Cargo $cargoVoluntario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->cargoArtista = Cargo::create(['nome' => 'Artista', 'slug' => 'artista']);
        $this->cargoVoluntario = Cargo::create(['nome' => 'Voluntário', 'slug' => 'voluntario']);
    }

    public function test_administrador_cadastra_artista_com_nome_do_palhaco_sem_espacos_extras(): void
    {
        $admin = $this->criarAdmin();

        $this->actingAs($admin)
            ->post(route('voluntarios.store'), [
                'name'                  => 'Maria Souza',
                'nome_doutor'           => '  Dra. Risadinha  ',
                'email'                 => 'maria@teste.com',
                'password'              => 'senha-segura',
                'password_confirmation' => 'senha-segura',
                'cargo_ids'             => [$this->cargoArtista->id],
            ])
            ->assertRedirect(route('voluntarios.index'));

        $voluntario = Voluntario::query()->where('email', 'maria@teste.com')->firstOrFail();

        $this->assertSame('Dra. Risadinha', $voluntario->nome_doutor);
        $this->assertSame('Maria Souza', $voluntario->nome_completo);
        $this->assertSame('Maria Souza', $voluntario->user->name);
    }

    public function test_nome_do_palhaco_e_ignorado_sem_cargo_de_artista(): void
    {
        $admin = $this->criarAdmin();

        $this->actingAs($admin)->post(route('voluntarios.store'), [
            'name'                  => 'João Lima',
            'nome_doutor'           => 'Dr. Indevido',
            'email'                 => 'joao@teste.com',
            'password'              => 'senha-segura',
            'password_confirmation' => 'senha-segura',
            'cargo_ids'             => [$this->cargoVoluntario->id],
        ]);

        $voluntario = Voluntario::query()->where('email', 'joao@teste.com')->firstOrFail();

        $this->assertNull($voluntario->nome_doutor);
    }

    public function test_nome_do_palhaco_aceita_no_maximo_255_caracteres(): void
    {
        $admin = $this->criarAdmin();
        $voluntario = $this->criarArtista('Dr. Original');

        $this->actingAs($admin)
            ->put(route('voluntarios.update', $voluntario), [
                ...$this->dadosEdicao($voluntario),
                'nome_doutor' => str_repeat('a', 256),
            ])
            ->assertSessionHasErrors('nome_doutor');

        $this->assertSame('Dr. Original', $voluntario->refresh()->nome_doutor);
    }

    public function test_administrador_pode_limpar_nome_do_palhaco(): void
    {
        $admin = $this->criarAdmin();
        $voluntario = $this->criarArtista('Dr. Original');

        $this->actingAs($admin)
            ->put(route('voluntarios.update', $voluntario), [
                ...$this->dadosEdicao($voluntario),
                'nome_doutor' => '   ',
            ])
            ->assertRedirect(route('voluntarios.index'));

        $this->assertNull($voluntario->refresh()->nome_doutor);
    }

    public function test_edicao_sem_o_campo_ou_sem_cargo_de_artista_preserva_nome_do_palhaco(): void
    {
        $admin = $this->criarAdmin();
        $voluntario = $this->criarArtista('Dr. Original');

        $this->actingAs($admin)->put(route('voluntarios.update', $voluntario), $this->dadosEdicao($voluntario));

        $this->assertSame('Dr. Original', $voluntario->refresh()->nome_doutor);

        $this->actingAs($admin)->put(route('voluntarios.update', $voluntario), [
            ...$this->dadosEdicao($voluntario),
            'nome_doutor' => '',
            'cargo_ids'   => [$this->cargoVoluntario->id],
        ]);

        $this->assertSame('Dr. Original', $voluntario->refresh()->nome_doutor);
    }

    public function test_busca_encontra_integrante_pelo_nome_do_palhaco(): void
    {
        $admin = $this->criarAdmin();
        $artista = $this->criarArtista('Dr. Pipoca');
        $this->criarArtista('Dra. Alegria');

        $this->actingAs($admin)
            ->get(route('voluntarios.index', ['busca' => 'Pipoca', 'cidade_id' => 'todas']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Voluntario/Index')
                ->has('voluntarios.data', 1)
                ->where('voluntarios.data.0.id', $artista->id)
                ->where('voluntarios.data.0.nome_doutor', 'Dr. Pipoca')
            );
    }

    private function criarAdmin(): User
    {
        $user = User::factory()->createOne();
        $cargo = Cargo::create(['nome' => 'Administrador', 'slug' => 'administrador']);
        $user->cargos()->attach($cargo);

        return $user;
    }

    private function criarArtista(string $nomeDoutor): Voluntario
    {
        $voluntario = Voluntario::query()->create([
            'nome_completo' => 'Artista ' . uniqid(),
            'nome_doutor'   => $nomeDoutor,
            'email'         => uniqid('artista_') . '@teste.com',
            'status'        => 'ativo',
        ]);

        $user = User::factory()->createOne([
            'voluntario_id' => $voluntario->id,
            'email'         => $voluntario->email,
        ]);
        $user->cargos()->attach($this->cargoArtista);

        return $voluntario;
    }

    private function dadosEdicao(Voluntario $voluntario): array
    {
        return [
            'name'      => $voluntario->nome_completo,
            'email'     => $voluntario->email,
            'cargo_ids' => [$this->cargoArtista->id],
        ];
    }
}
