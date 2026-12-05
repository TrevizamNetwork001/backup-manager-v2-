<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Backup Manager: acompanhe backups de equipamentos de rede, valide arquivos recebidos e identifique falhas antes de precisar restaurar.">
    <meta name="theme-color" content="#071a2b">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Backup Manager — backups de rede sob controle">
    <meta property="og:description" content="Receba, valide e acompanhe backups de equipamentos de rede em um só lugar.">
    <title>Backup Manager — backups de rede sob controle</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/landing.css') }}?v={{ filemtime(public_path('assets/landing.css')) }}">
</head>
<body>
<a class="skip-link" href="#conteudo">Ir para o conteúdo</a>
<header class="site-header">
    <div class="site-header__inner wrap">
        <a class="site-brand" href="{{ route('home') }}" aria-label="Backup Manager — página principal">
            <img src="{{ asset('favicon.svg') }}" alt="" width="42" height="42">
            <span>Backup <strong>Manager</strong><small>INFRASTRUCTURE BACKUP</small></span>
        </a>
        <nav class="site-nav" aria-label="Navegação principal">
            <a href="#como-funciona">Como funciona</a>
            <a href="#recursos">Recursos</a>
            @auth
                <a class="button button--small" href="{{ route('dashboard') }}">Abrir painel <span aria-hidden="true">↗</span></a>
            @else
                <a class="button button--small" href="{{ route('login') }}">Entrar no painel <span aria-hidden="true">↗</span></a>
            @endauth
        </nav>
    </div>
</header>

<main id="conteudo">
    <section class="hero wrap" aria-labelledby="hero-title">
        <div class="hero__copy">
            <span class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> Gestão de backups de infraestrutura</span>
            <h1 id="hero-title">Saiba o que foi salvo.<br><span>Antes de precisar restaurar.</span></h1>
            <p>O Backup Manager reúne o histórico dos equipamentos de rede, valida os arquivos recebidos e mostra quando um backup precisa de atenção.</p>
            <div class="hero__actions">
                @auth
                    <a class="button" href="{{ route('dashboard') }}">Acessar meu painel <span aria-hidden="true">→</span></a>
                @else
                    <a class="button" href="{{ route('login') }}">Acessar meu painel <span aria-hidden="true">→</span></a>
                @endauth
                <a class="text-link" href="#como-funciona">Conhecer o fluxo <span aria-hidden="true">↓</span></a>
            </div>
            <div class="hero__assurance"><x-icon name="check-circle" /> Histórico, arquivos e alertas na mesma instalação</div>
        </div>
        <div class="hero-visual" role="img" aria-label="Ilustração de um painel de acompanhamento de backups, sem dados reais de clientes">
            <div class="hero-visual__glow" aria-hidden="true"></div>
            <div class="preview">
                <div class="preview__top"><span class="preview__dots" aria-hidden="true"><i></i><i></i><i></i></span><span>Visão operacional</span><span class="preview__live"><i></i> Painel</span></div>
                <div class="preview__content">
                    <div class="preview__headline"><div><small>ACOMPANHAMENTO</small><strong>O estado dos backups, em uma tela.</strong></div><span class="preview__symbol"><x-icon name="dashboard-backups" /></span></div>
                    <div class="preview__metrics">
                        <div><span>Equipamentos</span><strong>Inventário</strong><small>por site e fabricante</small></div>
                        <div><span>Execuções</span><strong>Histórico</strong><small>sucesso ou falha</small></div>
                        <div><span>Arquivos</span><strong>Artefatos</strong><small>recebidos e validados</small></div>
                    </div>
                    <div class="preview__list-title"><span>Fluxo de acompanhamento</span><span>STATUS</span></div>
                    <div class="preview__row"><span class="preview__row-icon">01</span><span><strong>Coleta</strong><small>SSH ou envio pelo equipamento</small></span><span class="preview__pill">Recebido</span></div>
                    <div class="preview__row"><span class="preview__row-icon">02</span><span><strong>Validação</strong><small>arquivo e processamento</small></span><span class="preview__pill">Validado</span></div>
                    <div class="preview__row"><span class="preview__row-icon">03</span><span><strong>Monitoramento</strong><small>saúde, alertas e relatórios</small></span><span class="preview__pill preview__pill--blue">Visível</span></div>
                </div>
            </div>
            <div class="hero-visual__caption">Ilustração do fluxo · Sem dados reais de clientes</div>
        </div>
    </section>

    <section class="process-section" id="como-funciona" aria-labelledby="process-title">
        <div class="wrap">
            <div class="section-heading"><span class="eyebrow">DO EQUIPAMENTO AO HISTÓRICO</span><h2 id="process-title">Do envio à validação,<br><span>acompanhe cada backup.</span></h2><p>Veja quais arquivos foram aceitos, quais foram rejeitados e onde ocorreu uma falha.</p></div>
            <div class="process-grid">
                <article class="process-card"><span class="process-card__number">01</span><div class="process-card__icon"><x-icon name="backup" /></div><h3>Receba ou colete</h3><p>Cadastre equipamentos, políticas e credenciais para coleta por SSH ou recebimento de arquivos enviados por FTP.</p></article>
                <article class="process-card"><span class="process-card__number">02</span><div class="process-card__icon"><x-icon name="check-circle" /></div><h3>Confira o resultado</h3><p>Acompanhe execuções, arquivos aceitos e rejeições. O histórico distingue tentativa, sucesso e artefato disponível.</p></article>
                <article class="process-card"><span class="process-card__number">03</span><div class="process-card__icon"><x-icon name="health-pulse" /></div><h3>Enxergue o que importa</h3><p>Consulte a saúde dos backups, receba alertas no Telegram e use relatórios para investigar pendências.</p></article>
            </div>
        </div>
    </section>

    <section class="features-section wrap" id="recursos" aria-labelledby="features-title">
        <div class="section-heading"><span class="eyebrow">RECURSOS DO SISTEMA</span><h2 id="features-title">Uma operação organizada,<br><span>do cadastro à auditoria.</span></h2></div>
        <div class="feature-grid">
            <article><x-icon name="dashboard-devices" /><h3>Equipamentos e POPs</h3><p>Inventário por fabricante, tipo e ponto de presença (POP), com políticas vinculadas a cada equipamento.</p></article>
            <article><x-icon name="policy" /><h3>Políticas e retenção</h3><p>Defina agendamentos e limites de guarda conforme a necessidade de cada operação.</p></article>
            <article><x-icon name="dashboard-artifacts" /><h3>Arquivos e histórico</h3><p>Localize backups disponíveis e consulte registros de execuções e remoções.</p></article>
            <article><x-icon name="report" /><h3>Alertas e relatórios</h3><p>Veja equipamentos com atenção, configure avisos no Telegram e exporte relatórios.</p></article>
            <article><x-icon name="shield" /><h3>Acesso controlado</h3><p>Permissões de operador, auditoria de ações e credenciais protegidas na instalação.</p></article>
            <article><x-icon name="api" /><h3>API de leitura</h3><p>Consulte informações operacionais por integração com token e origens permitidas.</p></article>
        </div>
    </section>

    <section class="closing-section"><div class="wrap closing-section__inner"><div><span class="eyebrow">ACESSO À INSTÂNCIA</span><h2>Se um equipamento ficar sem backup,<br>saiba a tempo de agir.</h2><p>Entre no painel para acompanhar sua infraestrutura.</p></div>@auth<a class="button" href="{{ route('dashboard') }}">Abrir painel <span aria-hidden="true">→</span></a>@else<a class="button" href="{{ route('login') }}">Entrar no painel <span aria-hidden="true">→</span></a>@endauth</div></section>
</main>

<footer class="site-footer"><div class="wrap"><span>Backup Manager <span class="site-footer__separator" aria-hidden="true">·</span> Desenvolvido por Trevizam Network</span>@auth<a href="{{ route('dashboard') }}">Acesso ao painel <span aria-hidden="true">↗</span></a>@else<a href="{{ route('login') }}">Acesso ao painel <span aria-hidden="true">↗</span></a>@endauth</div></footer>
</body>
</html>
