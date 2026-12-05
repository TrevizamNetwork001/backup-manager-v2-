<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Backup Manager: acompanhe backups de equipamentos de rede, valide arquivos recebidos e configure notificações sobre falhas e rejeições.">
    <meta name="theme-color" content="#071a2b">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Backup Manager — backups de rede sob controle">
    <meta property="og:description" content="Receba, valide e acompanhe backups de equipamentos de rede com notificações sobre falhas.">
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
            <p>O Backup Manager reúne o histórico dos equipamentos de rede, valida os arquivos recebidos e permite configurar notificações quando um backup precisa de atenção.</p>
            <div class="hero__actions">
                @auth
                    <a class="button" href="{{ route('dashboard') }}">Acessar meu painel <span aria-hidden="true">→</span></a>
                @else
                    <a class="button" href="{{ route('login') }}">Acessar meu painel <span aria-hidden="true">→</span></a>
                @endauth
                <a class="text-link" href="#como-funciona">Conhecer o fluxo <span aria-hidden="true">↓</span></a>
            </div>
            <div class="hero__assurance"><x-icon name="check-circle" /> Histórico, validação e notificações em um só lugar</div>
        </div>
        <div class="hero-visual" role="region" aria-label="Prévia ilustrativa do painel com dados simulados" data-preview-carousel>
            <div class="hero-visual__glow" aria-hidden="true"></div>
            <div class="preview">
                <div class="preview__top"><span class="preview__dots" aria-hidden="true"><i></i><i></i><i></i></span><span>Demonstração do painel</span><span class="preview__live"><i></i> Simulado</span></div>
                <div class="preview__stage">
                    <div class="preview__content preview__slide" data-preview-slide>
                        <div class="preview__headline"><div><small>VISÃO GERAL</small><strong>Saiba quais backups precisam de atenção.</strong></div><span class="preview__symbol"><x-icon name="dashboard-backups" /></span></div>
                        <div class="preview__metrics">
                            <div><span>Equipamentos</span><strong>24</strong><small>cadastrados</small></div>
                            <div><span>Backups válidos</span><strong>23</strong><small>no período</small></div>
                            <div><span>Em atenção</span><strong>1</strong><small>para verificar</small></div>
                        </div>
                        <div class="preview__list-title"><span>Backups recentes</span><span>STATUS</span></div>
                        <div class="preview__row"><span class="preview__row-icon">01</span><span><strong>Roteador de borda</strong><small>backup processado</small></span><span class="preview__pill">Válido</span></div>
                        <div class="preview__row"><span class="preview__row-icon">02</span><span><strong>OLT de acesso</strong><small>arquivo disponível</small></span><span class="preview__pill">Concluído</span></div>
                        <div class="preview__row"><span class="preview__row-icon">03</span><span><strong>Switch de agregação</strong><small>último backup com falha</small></span><span class="preview__pill preview__pill--warning">Atenção</span></div>
                    </div>
                    <div class="preview__content preview__slide" data-preview-slide hidden>
                        <div class="preview__headline"><div><small>NOTIFICAÇÕES</small><strong>Fique sabendo quando algo mudar.</strong></div><span class="preview__symbol"><x-icon name="bell" /></span></div>
                        <div class="preview__metrics">
                            <div><span>Falhas</span><strong>1</strong><small>backup com problema</small></div>
                            <div><span>Rejeições</span><strong>1</strong><small>arquivo inválido</small></div>
                            <div><span>Recuperações</span><strong>1</strong><small>situação normalizada</small></div>
                        </div>
                        <div class="preview__list-title"><span>Exemplos de avisos</span><span>STATUS</span></div>
                        <div class="preview__row"><span class="preview__row-icon">01</span><span><strong>Backup com problema</strong><small>equipamento precisa de atenção</small></span><span class="preview__pill preview__pill--warning">Falha</span></div>
                        <div class="preview__row"><span class="preview__row-icon">02</span><span><strong>Arquivo rejeitado</strong><small>não passou na validação</small></span><span class="preview__pill preview__pill--warning">Rejeitado</span></div>
                        <div class="preview__row"><span class="preview__row-icon">03</span><span><strong>Backup normalizado</strong><small>nova execução concluída</small></span><span class="preview__pill">Resolvido</span></div>
                    </div>
                    <div class="preview__content preview__slide" data-preview-slide hidden>
                        <div class="preview__headline"><div><small>ORGANIZAÇÃO</small><strong>Infraestrutura e histórico reunidos.</strong></div><span class="preview__symbol"><x-icon name="dashboard-devices" /></span></div>
                        <div class="preview__metrics">
                            <div><span>POPs</span><strong>5</strong><small>pontos de presença</small></div>
                            <div><span>Políticas</span><strong>7</strong><small>configuradas</small></div>
                            <div><span>Arquivos</span><strong>186</strong><small>disponíveis</small></div>
                        </div>
                        <div class="preview__list-title"><span>Recursos da operação</span><span>STATUS</span></div>
                        <div class="preview__row"><span class="preview__row-icon">01</span><span><strong>Inventário</strong><small>equipamentos por POP</small></span><span class="preview__pill preview__pill--blue">Organizado</span></div>
                        <div class="preview__row"><span class="preview__row-icon">02</span><span><strong>Políticas de backup</strong><small>agendamento e retenção</small></span><span class="preview__pill preview__pill--blue">Configurado</span></div>
                        <div class="preview__row"><span class="preview__row-icon">03</span><span><strong>Auditoria</strong><small>histórico de ações</small></span><span class="preview__pill preview__pill--blue">Registrado</span></div>
                    </div>
                </div>
                <div class="preview__navigation" role="group" aria-label="Telas da demonstração">
                    <button type="button" data-preview-target="0" aria-pressed="true">Backups</button>
                    <button type="button" data-preview-target="1" aria-pressed="false">Notificações</button>
                    <button type="button" data-preview-target="2" aria-pressed="false">Organização</button>
                </div>
            </div>
            <div class="hero-visual__caption">Exemplo ilustrativo · Dados simulados, sem informações de clientes</div>
        </div>
    </section>

    <section class="process-section" id="como-funciona" aria-labelledby="process-title">
        <div class="wrap">
            <div class="section-heading"><span class="eyebrow">DO EQUIPAMENTO AO HISTÓRICO</span><h2 id="process-title">Do envio à validação,<br><span>acompanhe cada backup.</span></h2><p>Veja quais arquivos foram aceitos, quais foram rejeitados e onde ocorreu uma falha.</p></div>
            <div class="process-grid">
                <article class="process-card"><span class="process-card__number">01</span><div class="process-card__icon"><x-icon name="backup" /></div><h3>Receba ou colete</h3><p>Cadastre os equipamentos e configure como seus backups serão obtidos e armazenados.</p></article>
                <article class="process-card"><span class="process-card__number">02</span><div class="process-card__icon"><x-icon name="check-circle" /></div><h3>Confira o resultado</h3><p>Acompanhe execuções, arquivos aceitos e rejeições. O histórico distingue tentativa, sucesso e artefato disponível.</p></article>
                <article class="process-card"><span class="process-card__number">03</span><div class="process-card__icon"><x-icon name="bell" /></div><h3>Saiba quando agir</h3><p>Consulte a saúde dos backups e configure notificações sobre falhas e arquivos rejeitados.</p></article>
            </div>
        </div>
    </section>

    <section class="features-section wrap" id="recursos" aria-labelledby="features-title">
        <div class="section-heading"><span class="eyebrow">RECURSOS DO SISTEMA</span><h2 id="features-title">Uma operação organizada,<br><span>do cadastro à auditoria.</span></h2></div>
        <div class="feature-grid">
            <article><x-icon name="dashboard-devices" /><h3>Equipamentos e POPs</h3><p>Inventário por fabricante, tipo e ponto de presença (POP), com políticas vinculadas a cada equipamento.</p></article>
            <article><x-icon name="policy" /><h3>Políticas e retenção</h3><p>Defina agendamentos e limites de guarda conforme a necessidade de cada operação.</p></article>
            <article><x-icon name="dashboard-artifacts" /><h3>Arquivos e histórico</h3><p>Localize backups disponíveis e consulte registros de execuções e remoções.</p></article>
            <article><x-icon name="bell" /><h3>Notificações e relatórios</h3><p>Receba avisos sobre backups com problema e arquivos rejeitados; consulte relatórios para investigar as ocorrências.</p></article>
            <article><x-icon name="shield" /><h3>Acesso controlado</h3><p>Permissões de operador, auditoria de ações e credenciais protegidas na instalação.</p></article>
            <article><x-icon name="api" /><h3>API de leitura</h3><p>Consulte informações operacionais por integração com token e origens permitidas.</p></article>
        </div>
    </section>

    <section class="closing-section"><div class="wrap closing-section__inner"><div><span class="eyebrow">ACESSO À INSTÂNCIA</span><h2>Se um equipamento ficar sem backup,<br>saiba a tempo de agir.</h2><p>Entre no painel para acompanhar seus backups e configurar notificações.</p></div>@auth<a class="button" href="{{ route('dashboard') }}">Abrir painel <span aria-hidden="true">→</span></a>@else<a class="button" href="{{ route('login') }}">Entrar no painel <span aria-hidden="true">→</span></a>@endauth</div></section>
</main>

<footer class="site-footer"><div class="wrap"><span>Backup Manager <span class="site-footer__separator" aria-hidden="true">·</span> Desenvolvido por Trevizam Network</span>@auth<a href="{{ route('dashboard') }}">Acesso ao painel <span aria-hidden="true">↗</span></a>@else<a href="{{ route('login') }}">Acesso ao painel <span aria-hidden="true">↗</span></a>@endauth</div></footer>
<script>
(() => {
    const carousel = document.querySelector('[data-preview-carousel]');
    if (!carousel) return;

    const slides = [...carousel.querySelectorAll('[data-preview-slide]')];
    const buttons = [...carousel.querySelectorAll('[data-preview-target]')];
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let current = 0;
    let timer;

    function show(index) {
        current = index % slides.length;
        slides.forEach((slide, position) => { slide.hidden = position !== current; });
        buttons.forEach((button, position) => { button.setAttribute('aria-pressed', String(position === current)); });
    }

    function cycle() {
        window.clearInterval(timer);
        if (!document.hidden && !reducedMotion.matches) {
            timer = window.setInterval(() => show(current + 1), 7000);
        }
    }

    buttons.forEach((button, index) => button.addEventListener('click', () => {
        show(index);
        cycle();
    }));
    document.addEventListener('visibilitychange', cycle);
    reducedMotion.addEventListener('change', cycle);
    cycle();
})();
</script>
</body>
</html>
