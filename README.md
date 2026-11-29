# Plataforma de E-commerce

Loja online de venda de roupa, desenvolvida em **Laravel 13** no âmbito da unidade curricular de **Programação Web do lado do Servidor** (2026/2027), Licenciatura em Engenharia Informática, Universidade Fernando Pessoa.

## Autores

| Nome | GitHub |
|---|---|
| Diogo Vicente | [@DiogoVicente8](https://github.com/DiogoVicente8) |
| João Reis | [@joaoreis2121](https://github.com/joaoreis2121) |

## Descrição

Aplicação web do lado do servidor para uma loja de roupa, com dois perfis de utilizador:

- **Cliente**: consulta o catálogo, guarda favoritos, usa o carrinho, gere moradas, paga através do Stripe e acompanha as suas encomendas e notificações.
- **Administrador**: gere o catálogo (produtos, categorias, variantes, stock e imagens) e as encomendas.

## Estado atual

| Funcionalidade | Estado |
|---|---|
| Registo, login, recuperação de password e perfil (Laravel Breeze) | Feito |
| Perfis `admin` e `customer` com acessos diferenciados (middleware `admin`) | Feito |
| Painel de administração (base) | Feito |
| Modelo de dados: catálogo, encomendas e favoritos (migrações, models e seeders) | Feito |
| Gestão de encomendas no admin (listar, consultar, enviar, cancelar, reembolsar e arquivar) | Feito |
| CRUD de categorias no admin | Feito |
| CRUD de produtos no admin | Feito |
| Catálogo público, favoritos, carrinho, moradas e checkout | Feito |
| Login com Google (Laravel Socialite) | Implementado; requer credenciais OAuth |
| Pagamento Stripe com cartão e MB WAY, confirmação por webhook e portes | Implementado |
| Cancelamento de encomendas pendentes e reposição de stock | Feito |
| Reembolso Stripe e arquivo reversível de encomendas | Feito |
| Notificações na conta, emails em fila e anúncio de coleções | Implementado; entrega real de email por validar |
| Comprovativo de compra em PDF | Feito |
| API REST | Feito |
| Consumo de serviço externo (GEO API PT) | Feito |
| Testes automatizados | 192 testes e 1015 verificações na última execução completa |
| Cupões e publicação | Por implementar/configurar |

O fluxo Stripe foi validado no navegador em modo de teste para pagamento aprovado, recusado, abandonado, expiração forçada pela API e reembolso. Os eventos de pagamento e expiração foram recebidos pelo webhook. A suite automatizada habitual simula o Stripe e não substitui essa validação com o serviço.

Continuam por concluir a validação dos emails reais, a melhoria da recuperação de falhas entre a criação da sessão Stripe e a gravação da encomenda, e a preparação do ambiente de publicação.

## Encomendas, stock e arquivo

- O checkout reserva stock e cria uma encomenda **pendente**, com os artigos, a morada e os portes guardados no momento da compra.
- O pagamento é confirmado pelo Stripe; o administrador não pode marcar manualmente uma encomenda como paga.
- Uma encomenda pendente pode ser **cancelada** pelo cliente ou pelo administrador. A sessão Stripe é expirada antes de libertar o stock; se o pagamento já tiver sido concluído, o cancelamento é recusado. O webhook de expiração também cancela a encomenda e repõe stock uma única vez.
- Uma encomenda paga pode ser marcada como **enviada** pelo administrador.
- Encomendas pagas ou enviadas podem ser **reembolsadas** através do Stripe, pelo total, incluindo portes. O estado só passa a reembolsada quando o Stripe confirma o sucesso. O reembolso não repõe stock automaticamente.
- Só encomendas canceladas ou reembolsadas podem ser **arquivadas**. O arquivo preserva a encomenda, os artigos e os identificadores Stripe. No admin, usa o filtro **Mostrar arquivadas** para consultar o arquivo e **Retirar do arquivo** para voltar à lista principal. O histórico continua acessível ao cliente.
- O admin não disponibiliza eliminação definitiva de encomendas.

## Serviço externo

O fornecedor é o [GEO API PT](https://geoapi.pt), usado para preencher a localidade no formulário de moradas a partir do código postal. As variáveis `GEOAPI_URL` e `GEOAPI_TIMEOUT` configuram o endereço do serviço e o tempo limite do pedido. Em caso de falha, devolve vazio e o utilizador escreve a localidade.

## Páginas de erro e registo de eventos

As páginas 403, 404, 419, 429 e 500 apresentam mensagens em português, sem detalhes técnicos nem mensagens de exceção, e uma ligação para a página inicial. O layout é autónomo e não consulta a base de dados nem a sessão.

O canal `audit` regista alterações de estado feitas pelo admin, reembolsos, arquivo e retirada do arquivo, encomendas criadas pelo checkout, e criação, alteração e eliminação de produtos no admin. Guarda apenas identificadores, estados, origem e os valores de total e quantidade da encomenda, sem passwords, tokens, emails ou moradas completas.

O caminho configurado é `storage/logs/audit.log`, dentro de `Plataforma-de-E-commerce/`. A rotação diária cria ficheiros `audit-AAAA-MM-DD.log`, com retenção de 30 dias.

## API

A API REST versionada utiliza tokens Laravel Sanctum. Consulta a [documentação da API](docs/api.md) e a coleção Postman em `docs/postman_collection.json`.

## Configuração de produção

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://o-teu-dominio
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
```

Em produção, cria o administrador manualmente, porque o seeder não cria utilizadores de demonstração nesse ambiente. Configura a raiz pública do servidor para `Plataforma-de-E-commerce/public`, o serviço de email, as chaves Stripe do ambiente pretendido e o webhook HTTPS em `/api/stripe/webhook`.

Mantém um processo de fila supervisionado, configura backups da base de dados e dos ficheiros enviados e garante permissões de escrita em `storage/` e `bootstrap/cache/`. Na publicação de novas versões, executa `php artisan migrate --force`, `npm ci`, `npm run build` e `php artisan queue:restart`. Não uses o servidor `artisan serve` para produção.

## Tecnologias

- PHP 8.3 ou superior e Laravel 13
- Laravel Breeze (Blade) para autenticação
- Tailwind CSS, Alpine.js e Vite
- SQLite (em desenvolvimento)
- Pest para testes

## Requisitos

- PHP compatível com as dependências instaladas; o `composer.json` declara `^8.3`. Executa `composer check-platform-reqs` para confirmar os requisitos efetivos do ficheiro de lock.
- Extensões PHP necessárias, incluindo `mbstring`, `xml`, `dom`, `curl`, `openssl`, `fileinfo`, `sqlite3` e `pdo_sqlite`
- [Composer](https://getcomposer.org/)
- Node.js 20.19+ na série 20, ou 22.12+ nas séries seguintes, e npm (requisito do Vite instalado)
- Git
- Conta Stripe com chaves de teste e Stripe CLI para encaminhar webhooks em desenvolvimento

Confirma que o terminal usa o PHP e o `php.ini` corretos com `php -v`, `php --ini` e `php -m`. Um erro `could not find driver` com SQLite indica que falta ativar `pdo_sqlite` nesse PHP.


## Credenciais de demonstração

Criadas pelo `DatabaseSeeder`. A password de ambas é `password`.

| Perfil | Email | Acesso |
|---|---|---|
| Administrador | `admin@loja.test` | Painel em `/admin` |
| Cliente | `cliente@loja.test` | Área de cliente |

## Testes

```bash
php artisan test

# Executar apenas os testes das transições e do arquivo de encomendas
php artisan test --filter=AdminOrderTransitionsTest
```

O `phpunit.xml` configura SQLite em memória, email no driver `array` e filas síncronas. A extensão `pdo_sqlite` também é necessária para os testes. Os testes de pagamentos usam simulações do Stripe, sem cobranças reais.

## Instalação

```bash
# 1. Clonar o repositório
git clone https://github.com/DiogoVicente8/Plataforma-de-E-commerce.git
cd Plataforma-de-E-commerce/Plataforma-de-E-commerce

# 2. Instalar as dependências
composer install
npm ci
composer check-platform-reqs

# 3. Configurar o ambiente
cp .env.example .env
php artisan key:generate

# 4. Criar a base de dados SQLite
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"

# 5. Criar as tabelas e os dados de teste
php artisan migrate --seed

# 6. Ligar a pasta de imagens (necessário para ver as fotografias dos produtos)
php artisan storage:link

# 7. Compilar os ficheiros de front-end
npm run build
```

No Windows (PowerShell), usa `Copy-Item .env.example .env` em vez de `cp .env.example .env`, se necessário. O comando PHP do passo 4 funciona também no Windows. Copia o `.env` apenas na primeira instalação, para preservar configurações existentes.

Para atualizar uma instalação existente, instala as dependências, executa `php artisan migrate` e recompila com `npm run build`. `migrate:fresh` apaga as tabelas existentes e não é necessário para aplicar atualizações.

> O projeto Laravel está na pasta `Plataforma-de-E-commerce/` dentro do repositório. Os comandos acima devem ser executados nessa pasta.

## Executar

```bash
php artisan serve
```

A aplicação fica disponível em `http://127.0.0.1:8000`. Usa o mesmo endereço em `APP_URL` e no navegador. Em desenvolvimento, para recompilar o front-end automaticamente, corre também `npm run dev` num segundo terminal.

Mantém o processamento das notificações por email ativo noutro terminal:

```bash
php artisan queue:work
```

As notificações da conta são gravadas imediatamente; os emails de encomendas e anúncios de coleções são processados pela fila. Depois de alterar o código ou a configuração, reinicia o worker. Consulta falhas com `php artisan queue:failed`.

## Configurar Stripe em desenvolvimento

Preenche o `.env` com as chaves de teste da tua conta, sem as guardar no Git:

```env
STRIPE_KEY=pk_test_SUBSTITUIR
STRIPE_SECRET=sk_test_SUBSTITUIR
STRIPE_WEBHOOK_SECRET=whsec_SUBSTITUIR
CASHIER_CURRENCY=eur
SHIPPING_COST_CENTS=490
SHIPPING_FREE_FROM_CENTS=7500
```

Os valores padrão são **4,90 € de portes**, com envio grátis a partir de **75,00 €** de artigos. Os portes ficam guardados na encomenda e aparecem no checkout, no Stripe e no detalhe da encomenda no admin.

Com o servidor local em execução, autentica a Stripe CLI na mesma conta das chaves de teste e inicia o encaminhamento:

```bash
stripe login
stripe listen --events checkout.session.completed,checkout.session.expired --forward-to http://127.0.0.1:8000/api/stripe/webhook
```

Copia o segredo `whsec_...` apresentado pelo listener para `STRIPE_WEBHOOK_SECRET` e executa `php artisan config:clear`. Mantém o listener ativo durante os testes. O segredo do listener pode ser diferente do segredo de um endpoint configurado no Dashboard. Esta aplicação usa `/api/stripe/webhook` para as encomendas; não encaminhes estes eventos para a rota padrão `/stripe/webhook` do Cashier.

O webhook valida a assinatura e, na confirmação do pagamento, a moeda e o total. A página de retorno também consulta o Stripe para confirmar pagamentos, mas a expiração automática da reserva depende da receção do webhook de expiração.

## Configurar email e Google

O `.env.example` usa SMTP, mas não inclui a password do fornecedor. Configura `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` e `MAIL_FROM_ADDRESS` com os dados do teu serviço para receber mensagens reais.

Para desenvolvimento sem envio de email, usa `MAIL_MAILER=log`: os links de verificação e recuperação de password aparecem em `storage/logs/laravel.log`. Os emails em fila só aparecem no log depois de serem processados pelo worker. Executa `php artisan config:clear` e reinicia o worker após alterar estas definições.

O login com Google requer as seguintes variáveis, incluindo as que ainda não constam do `.env.example`:

```env
GOOGLE_CLIENT_ID=SUBSTITUIR
GOOGLE_CLIENT_SECRET=SUBSTITUIR
GOOGLE_REDIRECT_URI=http://127.0.0.1:8000/auth/google/callback
```

Regista o mesmo URI de callback na configuração OAuth do Google. O login habitual com email e password continua disponível sem esta integração.

## Estrutura do projeto

```
app/
  Enums/                 Enums (UserRole, OrderStatus)
  Http/
    Controllers/         Controladores (Admin/ para o painel de administração)
    Middleware/          Middleware (ex.: EnsureUserIsAdmin)
    Requests/            Validação (Form Requests)
  Models/                Modelos Eloquent
  Notifications/         Notificações na conta e por email
  Services/              Integrações Stripe e códigos postais
  Support/               Utilitários (ex.: Money, formatação de euros)
database/
  migrations/            Migrações
  factories/             Factories
  seeders/               Dados de teste
resources/views/         Vistas Blade
routes/                  Rotas (web.php, auth.php, api.php)
tests/                   Testes Pest
```

## Modelo de dados

Os preços são guardados em cêntimos (inteiros). Os artigos de uma encomenda guardam o nome e o preço do produto no momento da compra, para o histórico não mudar se o produto for alterado ou apagado. A encomenda guarda o total com portes, a morada de entrega, os identificadores Stripe e a data de arquivo (`archived_at`), sem alterar o estado comercial quando é arquivada. Os favoritos são a relação de muitos-para-muitos entre utilizadores e produtos.

```mermaid
erDiagram
    users ||--o{ orders : "faz"
    users ||--o{ favorites : "marca"
    products ||--o{ favorites : "é marcado em"
    categories ||--o{ products : "agrupa"
    products ||--o{ product_variants : "tem"
    products ||--o{ product_images : "tem"
    orders ||--|{ order_items : "contém"
    products |o--o{ order_items : "origina"

    users {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at
        string password
        string role
        string remember_token
    }
    categories {
        bigint id PK
        string name
        string slug UK
        text description
    }
    products {
        bigint id PK
        bigint category_id FK
        string name
        string slug UK
        text description
        uint price_cents
        boolean is_active
    }
    product_variants {
        bigint id PK
        bigint product_id FK
        string size
        string color
        string sku UK
        uint stock
        uint price_cents
    }
    product_images {
        bigint id PK
        bigint product_id FK
        string path
        string alt_text
        usmallint position
    }
    orders {
        bigint id PK
        bigint user_id FK
        string status
        ubigint total_cents
        uint shipping_cents
        text shipping_address
        string stripe_checkout_session_id
        string stripe_payment_intent_id
        timestamp archived_at
    }
    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        bigint product_variant_id FK
        string product_name
        uint quantity
        uint unit_price_cents
    }
    favorites {
        bigint id PK
        bigint user_id FK
        bigint product_id FK
    }
```

## Licença

Projeto académico, desenvolvido para fins de avaliação.
