# Faltou 💡🚰

**Faltou** is a community-driven platform for reporting and tracking power and water outages across Portugal. Built with speed, resilience, and simplicity in mind, it helps communities react faster to service disruptions even in areas with unstable connectivity.

![Faltou Social Preview](public/images/og-card.png)

## 📌 Features

- **Quick Reports**: Easily report electricity or water outages with just a few clicks.
- **Real-time Map**: Visualize active incidents across the country.
- **24-Hour Lifecycle**: Alerts are automatically archived after 24 hours to ensure the data remains fresh and relevant.
- **Connection Resilience**: Designed to work under poor network conditions using local caching and lightweight map implementations.
- **Privacy First**: No mandatory registration. Share only what's necessary to help others.

## 🛠️ Tech Stack

- **Framework**: [Laravel 12](https://laravel.com)
- **Styling**: [Tailwind CSS v4](https://tailwindcss.com)
- **Frontend Tooling**: [Vite](https://vitejs.dev)
- **Testing**: [Pest PHP](https://pestphp.com)
- **Deployment**: Optimized for standard PHP/Laravel environments.

## 🚀 Getting Started

### Prerequisites

- PHP 8.2 or higher
- Composer
- Node.js & NPM

### Installation

1. **Clone the repository**:
   ```bash
   git clone https://github.com/your-username/faltou.git
   cd faltou
   ```

2. **Run the setup script**:
   The project includes a convenient setup script that handles composer installation, environment configuration, key generation, migrations, and asset building.
   ```bash
   composer run setup
   ```

3. **Start the development servers**:
   ```bash
   composer run dev
   ```

## 📖 Development Commands

- `composer run dev`: Starts all necessary services (Vite, Laravel server, queue listener, logs).
- `composer run test`: Runs the Pest test suite.
- `npm run build`: Compiles assets for production.

## 🇵🇹 Sobre o Projeto (PT-PT)

O **Faltou** é uma rede comunitária de alertas de falhas de luz e água em Portugal. 

### Como funciona?
1. **Localização**: Escolha o concelho, use o GPS ou marque o local no mapa.
2. **Aviso Rápido**: Partilhe o que faltou (eletricidade ou água).
3. **Comunidade**: Os alertas ficam visíveis durante 24 horas para dar contexto a quem está por perto.

## Utilização sem internet

A primeira visita requer HTTPS (ou localhost) e os ficheiros de produção de `npm run build`. O service worker guarda as oito páginas, o tipo de letra e os recursos locais. Mantenha `/build/manifest.json` acessível. Os mapas de ruas e a pesquisa inversa de endereços necessitam de rede. A escolha de concelho funciona sem GPS nem rede.

Os envios ficam no armazenamento local do navegador até haver ligação e o site estar aberto. Expiram 24 horas após a criação. Antes de ativar esta versão no servidor, execute `php artisan migrate --force` para criar os identificadores únicos de envio. O ponto azul no mapa inicial é privado. Ao publicar um aviso, o ponto escolhido e o texto são públicos.

Os nomes e distritos em [concelhos.json](resources/js/concelhos.json) foram adaptados de [Open Admin Data](https://github.com/open-admin-data/portugal-administrative-divisions). Os 308 pontos de referência aproximados provêm dos registos ADM2 de [GeoNames Portugal](https://download.geonames.org/export/dump/PT.zip), cruzados pelo nome e região. Dados sob [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).

## Consulta por agentes

Adicione o servidor MCP em `https://faltou.pt/api/mcp` com transporte Streamable HTTP, sem credenciais. A ferramenta de leitura `consultar_avisos` aceita `{"locality":"Lisboa"}` ou `{}` para Portugal. Devolve contagens comunitárias das últimas 24 horas e hora da consulta. Os navegadores com WebMCP podem usar a mesma consulta.

- `GET /api/summary?locality=Lisboa` devolve o resumo em JSON. O nome da localidade deve corresponder ao registo.
- `GET /.well-known/search?q=agua` pesquisa os títulos e descrições das páginas públicas.
- As páginas aceitam `Accept: text/markdown`. Na CDN, respeite `Vary: Accept` e encaminhe `/.well-known/` para o Laravel, incluindo as extensões JSON e Markdown.
- A descoberta começa em `/llms.txt`, `/.well-known/api-catalog` e `/.well-known/mcp/server-card.json`.

Execute `php artisan test` e `node --test tests/JS/*.mjs` para validar a API, o protocolo MCP, a fila de envios e o controlo de localização.

## 📄 License

This project is open-sourced software licensed under the [MIT license](LICENSE).

### Consulta A2A e várias localidades

O [cartão A2A](https://faltou.pt/.well-known/agent-card.json) descreve a interface JSON-RPC 1.0 em `POST /api/a2a`. Envie `A2A-Version: 1.0` e uma mensagem de texto com o nome exato da localidade ou com «Portugal». A resposta imediata inclui os totais em `result.message.metadata.summary`.

O [catálogo ARD](https://faltou.pt/.well-known/ai-catalog.json) reúne os descritores públicos. O [auth.md](https://faltou.pt/auth.md) documenta como obter uma credencial anónima de leitura de 15 minutos para consultar até cinco localidades por pedido. As consultas individuais, MCP e A2A continuam públicas.
