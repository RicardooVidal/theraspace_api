# Theraspace API

## Build de produção

Na raiz da API:

```bash
docker build -f Dockerfile.prod -t theraspace-api:local .
```

O build instala as dependências sem os pacotes de desenvolvimento. Depois de
copiar a aplicação, gera o autoload otimizado e executa o `package:discover`
por meio do script `post-autoload-dump` do Composer. Caches PHP gerados no
ambiente local não entram na imagem.

A extensão `pcntl` permite que o worker Laravel trate sinais de encerramento.
O Dockerfile local continua usando sua configuração de desenvolvimento.

## Deploy do Telescope

1. Configure o ambiente de produção, incluindo `APP_ENV=production`,
   `APP_DEBUG=false`, `APP_URL` com a URL pública do backend,
   `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis` e uma `APP_KEY` persistente.
2. Confirme as credenciais PostgreSQL e Redis. O Telescope usa a conexão
   `telescope`, separada da conexão dos tenants e fixa no schema `public`.
3. Reconstrua as imagens do backend e do frontend. A rota `/telescope` do
   frontend precisa fazer parte do novo build.
4. Execute `php artisan migrate --force` em um container da nova imagem,
   com as variáveis e a rede de produção disponíveis, antes de liberar a
   nova versão. Isso cria as tabelas do Telescope e corrige o campo `uuid`
   adicional da tabela `sessions`, permitindo persistir a autenticação.
5. Recrie os serviços da API, do worker e do scheduler com a nova imagem.
   O worker deve executar `php artisan queue:work redis`; o scheduler deve
   executar `schedule:run` a cada minuto, incluindo a limpeza diária do
   Telescope configurada em `routes/console.php`.

As migrations são uma etapa do deploy, não do build da imagem. O build não
precisa se conectar ao banco ou ao Redis.

### Permissões dos volumes

O serviço `storage-init` ajusta o proprietário dos volumes público e privado
para `www-data:www-data` e permite leitura/escrita ao proprietário e ao grupo.
API, worker e scheduler aguardam a conclusão desse serviço. Worker e scheduler
executam como `www-data`, assim como os processos PHP-FPM que atendem a API.

Após atualizar o Compose, aplique a correção aos volumes existentes:

```bash
docker compose --env-file .env.production -f docker-compose.prod.yaml up -d --force-recreate storage-init api queue-worker scheduler
```

O serviço `storage-init` termina com status `Exited (0)` após o ajuste; isso
é esperado. Não remova os volumes para corrigir permissões.

Ao executar comandos manuais que geram arquivos, use o mesmo usuário:

```bash
docker compose --env-file .env.production -f docker-compose.prod.yaml exec --user www-data api php artisan tinker
```

### Roteamento e autenticação

Para registrar todas as categorias também em produção, configure
`TELESCOPE_RECORD_ALL=true`. Com a opção desativada, fora do ambiente local
o filtro aceita somente exceções reportáveis, requisições e jobs com falha,
tarefas agendadas e entradas com tags monitoradas. As opções de cada watcher,
incluindo os métodos HTTP ignorados, continuam sendo respeitadas.

- O frontend usa `/telescope` para solicitar acesso com o token Sanctum.
- Em produção, configure `TELESCOPE_PATH=backend/telescope`, como no
  `.env.production.example` do ambiente.
- O backend recebe `/api/telescope-access`, `/telescope-access/*` e
  `/backend/telescope`, incluindo `/backend/telescope/telescope-api/*`.
- O frontend continua recebendo `/telescope`. O Caddy preserva os caminhos
  enviados ao backend usando `handle`, sem remover prefixos.
- O usuário precisa ser autorizado pelo gate `viewTelescope`.
- A versão instalada do Telescope embute seus arquivos CSS e JavaScript na
  página; não é necessário publicar assets em `public/vendor/telescope`.

O Compose de produção deve apontar seus contextos de build e o volume
`public` do Nginx para os diretórios usados no servidor. No arquivo atual,
esses caminhos são `../api` e `../frontend`; confira-os ao montar o pacote.

### Aplicar o roteamento no servidor

O ambiente contém `nginx/Caddyfile` e `docker-compose.caddy.yaml` com os
aliases `theraspace-api` e `theraspace-frontend` na rede `proxy`.

Se o Caddy já está instalado em um Compose separado, copie o conteúdo de
`nginx/Caddyfile` para o `Caddyfile` montado por esse serviço. O Compose
existente pode continuar montando `./Caddyfile:/etc/caddy/Caddyfile:ro`.
Não é necessário iniciar um segundo Caddy.

Na pasta desse Compose, valide e recarregue a configuração:

```bash
docker compose exec caddy caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile
docker compose exec caddy caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile
```

Na pasta do Compose da aplicação, adicione
`TELESCOPE_PATH=backend/telescope` ao `.env.production` e recrie os serviços
para carregar a variável atualizada (reiniciar apenas não atualiza o ambiente):

```bash
docker compose --env-file .env.production -f docker-compose.prod.yaml up -d --force-recreate api queue-worker scheduler
docker compose --env-file .env.production -f docker-compose.prod.yaml exec api php artisan config:clear
docker compose --env-file .env.production -f docker-compose.prod.yaml exec api php artisan route:clear
```

O acesso começa em `http://10.0.1.15/telescope` e termina no painel em
`http://10.0.1.15/backend/telescope` após a validação da sessão.
