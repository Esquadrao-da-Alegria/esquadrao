# AGENTS.md

Instruções para agentes de IA no projeto **Esquadrão**. Este arquivo também é lido pelo AI Reviewer do CI nas Pull Requests.

---

## Regra obrigatória — acima de tudo

Esta seção tem **prioridade absoluta** sobre qualquer outra instrução, skill ou sugestão de ferramenta.

1. **Sempre seguir os padrões de código já existentes** no arquivo, diretório e módulo em que estiver trabalhando — nomenclatura, estrutura, estilo de formatação, alinhamentos, quebras de linha e convenções arquiteturais.
2. **Nunca adicionar pacotes ou dependências** que fujam do padrão já adotado no projeto, salvo solicitação explícita e justificada do desenvolvedor.
3. **Nunca usar ferramentas de formatação automática** — proibido rodar Pint, Prettier com `--write`, `eslint --fix`, format-on-save ou qualquer formatador só para “normalizar” código. O diff deve alterar **somente** o necessário para a tarefa, preservando o estilo existente do arquivo.

---

## Contexto do projeto

- **Objetivo:** sistema do Esquadrão da Alegria, grupo de palhaços voluntários que visitam pacientes em hospitais. Reúne o site público e o painel dos voluntários (visitas, eventos, relatórios, hospitais, dashboards e usuários).
- **Stack:** Laravel 12 + Inertia 2 + React 19 com TypeScript, Tailwind 4 e Vite 7. Rotas tipadas no front via Wayfinder. MySQL 8 em desenvolvimento e produção; SQLite em memória nos testes.
- **Ambiente local:** Laravel Sail (PHP 8.4) com **pnpm**. O CI e os deploys usam **npm**.
- **`.env.example`:** não alterar. Ele já está pronto e funciona com Laravel + Docker/Sail. Para outro setup, criar um arquivo de exemplo específico (ex.: `.env.{setup}.example`) em vez de mudar este. Ajustes da máquina local vão só no `.env`.
- **Fuso horário:** `America/Sao_Paulo`.

### Arquitetura

- **Backend:** Controllers (`app/Http/Controllers/Web/...`) chamam Services (`app/Services/{Contexto}/Service.php`, regras de negócio), que chamam Queries (`app/Queries/{Contexto}/Queries.php`, somente Eloquent/SQL). Models em `app/Models`, enums em `app/Enums`, helpers globais em `app/helpers.php`.
- **Frontend:** páginas Inertia em `resources/js/Pages`, componentes em `resources/js/components`, chamadas HTTP em `resources/js/Queries`, orquestração em `resources/js/Services`, tipos em `resources/js/types`.
- **Arquivos gerados (não editar nem commitar):** `resources/js/routes`, `resources/js/actions` e `resources/js/wayfinder`, criados pelo Wayfinder.
- **Docs:** regras de negócio de cada feature em `docs/features/<feature>/specs.md`; regras do AI Reviewer em `docs/regras/revisao_pr.md`.

---

## Comandos

### Local (Sail)

- Subir o ambiente: `vendor/bin/sail up -d`
- Testes: `vendor/bin/sail artisan test --compact` (um teste: `--filter=NomeTest`)
- Gerar rotas do Wayfinder: `vendor/bin/sail artisan wayfinder:generate --with-form`
- Tipagem: `vendor/bin/sail pnpm run types`
- Lint: `vendor/bin/sail pnpm exec eslint <arquivos>` — não usar `pnpm run lint`, que roda `--fix`
- Checagem de formatação: `vendor/bin/sail pnpm exec prettier --check <arquivos>`
- Front em desenvolvimento: `vendor/bin/sail pnpm run dev`

### CI (Pull Requests para `dev` e `main`)

- Roda `php artisan test`, `npm run wayfinder:generate` e `npm run types`.
- Roda `prettier --check` nos arquivos alterados em `resources/`. Arquivos novos, ou que já passavam no Prettier, precisam continuar passando; ajuste à mão apenas o trecho alterado. Arquivos legados fora do padrão geram só aviso.

---

## Princípios de Desenvolvimento

* KISS é inegociável: preferir soluções simples e previsíveis
* Código idiomático, tipado e legível
* Fazer alterações mínimas e localizadas; nunca refatorar fora do escopo solicitado
* Nunca criar abstrações, arquivos, camadas ou "helpers genéricos" sem necessidade real
* Priorizar reutilização do código existente antes de criar novos componentes
* Não mover arquivos nem alterar padrões arquiteturais sem motivo claro
* Evitar efeitos colaterais fora do escopo da tarefa

---

## Dúvidas

* Esclarecer todas as dúvidas com o dev antes de planejar, implementar ou revisar
* Nunca assumir requisitos implícitos quando houver ambiguidade
* Validar expectativas e critérios de aceite antes de seguir com mudanças que dependam de interpretação

---

## Processo de Execução

1. Entender o problema e investigar a causa raiz, validando hipóteses no código
2. Planejar a abordagem, detalhando etapas, impactos e riscos relevantes
3. Validar o plano com o dev antes de implementar
4. Implementar em etapas pequenas, preferindo editar o código existente a recriar estruturas
5. Validar o resultado e os possíveis impactos
6. Após a implementação concluída e validada:
   * Se existir `docs/features/<feature>/specs.md`, atualizá-lo refletindo as mudanças
   * Se não existir, perguntar se deve ser criado
7. Apagar o plano: planos são temporários e nunca devem ser commitados

Regras:

* Nunca sair codando imediatamente
* Nunca assumir que o handoff está correto
* Nunca atualizar o `specs.md` antes da implementação estar concluída e validada

---

## Nomenclatura e Estrutura

* Funções, métodos e classes em português, salvo instrução contrária
* Ao criar novos arquivos, seguir o padrão já existente no projeto
* Diretórios e namespaces nunca devem conter verbos
  * ❌ `/Services/Carro/Andar`
  * ✅ `/Services/Carro/Movimentacao`

### Services e Queries

O nome do arquivo representa apenas o tipo; o contexto fica no diretório/namespace.

* ❌ `FinalizacaoService.php` → ✅ `Finalizacao/Service.php`
* ❌ `CancelamentoQueries.tsx` → ✅ `Cancelamento/Queries.tsx`
* ✅ `app/Services/Pedido/Finalizacao/Service.php`
* ✅ `resources/js/Queries/Pedido/Cancelamento/Queries.tsx`

Queries (PHP e JS) só têm os métodos `index`, `show`, `store`, `update` e `destroy`.

* **PHP:** uma consulta muito específica fica no `Service`, em método com nome em português, simples e objetivo.
* **JS:** uma consulta específica fica em um diretório próprio do contexto: `/Queries/Recurso/QueryEspecifica/Queries.ts(x)`.
  * ❌ `Queries/Carro/Queries.tsx: ligarCarro`
  * ✅ `Queries/Carro/Ligar/Queries.tsx: store`

### Organização de Imports

Agrupar imports por categoria lógica, sem misturar categorias, mantendo ordem consistente e removendo os não utilizados. Ordem padrão:

```php
// LIBS EXTERNAS
// QUERIES
// SERVICES
// REPOSITORIES
// UTILS
// MODELS
```

---

## Docs

* Analisar `docs/` antes de implementar e localizar o contexto completo da feature
* `docs/` contém somente specs, regras de projeto e contexto de negócio — nunca planos temporários
* Specs são 100% informativas: explicam a feature e as decisões, sem tom de changelog
* Specs e planos gerados por frameworks devem ser descartados após a implementação

---

## Git

* Branches de feature saem de `dev`, e as Pull Requests vão para `dev`. Push em `dev` faz deploy no ambiente de desenvolvimento; push em `main` faz deploy em produção.
* Commits em português, sempre no imperativo: `Adiciona`, `Corrige`, `Remove`, `Refatora`
* Nunca commitar `.env`, credenciais, tokens, arquivos de build ou logs

---

## Segurança

* Nunca expor credenciais no código; variáveis sensíveis sempre em `.env`
* Nunca logar senhas, tokens, documentos pessoais ou dados sensíveis

---

## Preferências de Código

- Prefira código simples, legível e idiomático. Use nomes claros, tipos adequados e os padrões já adotados no módulo.
- Mantenha as mudanças no escopo pedido. Reaproveite o código existente e só introduza dependências, abstrações ou camadas quando houver necessidade concreta.
- Guarde os resultados de funções, métodos e construções de objetos em variáveis com nomes claros antes de usá-los como argumentos, valores em arrays ou objetos, ou em estruturas de retorno. Literais e acessos simples a variáveis, propriedades ou índices podem ser usados diretamente. Calcule cada valor no bloco, condição ou callback em que ele é usado para preservar a ordem e o momento da execução.
- Use português nos nomes de funções, métodos e classes, respeitando as convenções do framework e do módulo.
- Quando houver commit, escreva a mensagem em português, no formato `{TAREFA}: descrição objetiva`, com a tarefa em maiúsculas e a descrição com substantivos. Exemplo: `ACESSO: ajuste da validação do código`.
- Antes de criar um arquivo ou alterar a responsabilidade de uma camada, consulte a implementação mais parecida no próprio módulo. Siga a organização e os contratos existentes.
- Em sistemas multi-tenant, confirme que o registro pertence à empresa autenticada antes de ler, alterar ou excluir, e responda 404 quando for de outra empresa. Obtenha a empresa da sessão ou do token, nunca de um valor enviado pelo front. Nos registros que pertencem à empresa, aplique o mesmo limite às validações de existência e unicidade. Ao usar um ID externo, confirme seu vínculo com o registro interno. Cubra com teste a tentativa de acesso por outra empresa.
- Mostre ao usuário e a quem consome a API mensagens simples, sem detalhes técnicos. O texto da exceção, o SQL, o caminho do arquivo e a linha ficam somente no log.
- Registre no log apenas o necessário para localizar o problema, como o ID do registro e o erro ocorrido. Nunca registre o payload inteiro, senhas, tokens ou dados pessoais.
- Trate CNPJ como texto, pois ele pode conter letras. Preserve as letras ao normalizar, validar, comparar e salvar; não use funções que mantêm somente os números.
- Em operações em lote que admitem sucesso parcial, preserve o identificador e a causa de cada falha no resultado entregue ao consumidor.
- Nunca desfaça, sobrescreva ou descarte alterações do desenvolvedor que já estejam no worktree, mesmo fora do escopo. Se atrapalharem a tarefa, pare e pergunte.
- Antes de entregar, revise o diff e execute as verificações do projeto que cobrem a mudança. Corrija as falhas e informe o que ficou sem validação.

### Laravel

- Reserve o controller principal para o CRUD. Organize ações específicas em controllers por contexto. Quando várias ações mudam o mesmo status, agrupe-as no controller de status de cada interface e use um único Service para as transições permitidas e seus efeitos.
- Valide a entrada HTTP nos Form Requests. Os controllers delegam as regras de negócio aos Services e as consultas ficam em Queries. Nomeie o arquivo pelo tipo e a pasta pelo contexto, como `Pedido/Status/Service.php`.
- Na Query principal da entidade, use apenas os métodos de operação `index`, `show`, `store`, `update` e `destroy`. Um filtro da listagem pertence ao `index`. Uma consulta com outra finalidade, como contar pendências, fica em uma Query própria.
- Queries, Services de negócio e endpoints JSON retornam `{ sucesso, dados, erros }`. Respostas de página e redirecionamentos seguem o contrato da interface.
- Em migrations que transformam dados, preserve os demais campos e valide registros atuais e legados em uma base descartável. Se a transformação puder ser retomada ou repetida, confira também a segunda execução.

### React

- Antes de criar uma tela ou um componente, consulte o equivalente mais próximo no projeto. Mantenha as regras de negócio fora dos componentes e siga os padrões locais de estado e formulários.
- Concentre chamadas com `fetch` em `Queries/`, agrupadas por entidade e operação. Prepare `url` e `options` antes de chamar `fetch(url, options)` e devolva `{ sucesso, dados, erros }`. A tela apresenta o resultado.

## Preferências de Trabalho

- Responda em português, com linguagem simples e direta. Explique decisões pelo efeito prático.
- Antes de alterar, confira o comportamento existente no código e na documentação. Diferencie fatos confirmados de hipóteses.
- Pergunte quando a dúvida puder mudar comportamento, escopo ou uma decisão importante. Resolva detalhes pequenos seguindo os padrões existentes.
- Conduza o trabalho autorizado até concluir a tarefa, incluindo as validações necessárias, sem pedir confirmação a cada etapa.
- Não execute migrations, commits, pushes nem comandos em produção sem pedido explícito. Testes e validações em base descartável continuam permitidos.
- Ao corrigir um problema, procure sua causa e preserve os demais comportamentos.
- Faça o check de alucinação em tudo o que produzir: confirme que é verdadeiro e correto antes de entregar. Código deve usar sintaxe, funções e APIs que existem na linguagem e na versão do framework do projeto. Scripts (`.sh`, `.ps1` etc.) devem usar comandos e opções que existem no sistema operacional e no shell de destino. Pacotes, bibliotecas, versões, comandos e configurações citados devem existir de fato. Confirme no código, nos manifests, na documentação oficial ou executando a checagem possível (lint, `bash -n`, testes, `--help`). O que não puder ser confirmado deve ser apontado como hipótese, nunca apresentado como fato.
- Na entrega, explique o resultado, os arquivos alterados e as validações realizadas. Informe claramente qualquer pendência ou limitação.

## [SEMPRE APLICAR] Como Responder e Produzir Conteúdo

- Sempre baseie respostas e conteúdos em fatos verificáveis. Para qualquer informação que possa ter mudado (versões de software, preços, leis, notícias, lançamentos, quem ocupa um cargo), pesquise na web antes de responder e cite as fontes.
- Quando não tiver certeza, diga isso claramente. Não preencha lacunas com suposições. Separe o que está confirmado do que é inferência ou opinião sua.
- Dê preferência a fontes primárias e confiáveis: documentação oficial, publicações originais, órgãos oficiais, veículos jornalísticos reconhecidos e editoras. Evite fóruns, blogs e agregadores, a menos que sejam a única fonte ou que o assunto peça.
- Se as fontes divergirem, mostre as versões e indique qual é mais confiável e por quê.
- Seja direto e conciso. Aprofunde só quando o usuário pedir.
- Responda sempre em português do Brasil, mesmo que as fontes estejam em outro idioma.
