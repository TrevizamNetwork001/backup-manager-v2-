<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#071a2b">
    <title>Entrar — Backup Manager</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('assets/landing.css') }}?v={{ filemtime(public_path('assets/landing.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/login.css') }}?v={{ filemtime(public_path('assets/login.css')) }}">
</head>
<body class="access-page">
<a class="skip-link" href="#conteudo">Ir para o conteúdo</a>
<header class="site-header">
    <div class="site-header__inner wrap">
        <a class="site-brand" href="{{ route('home') }}" aria-label="Backup Manager — página principal">
            <img src="{{ asset('favicon.svg') }}" alt="" width="42" height="42">
            <span>Backup <strong>Manager</strong><small>INFRASTRUCTURE BACKUP</small></span>
        </a>
        <a class="access-back" href="{{ route('home') }}"><span aria-hidden="true">←</span> Voltar à página principal</a>
    </div>
</header>

<main id="conteudo" class="access-main wrap">
    <section class="access-intro" aria-labelledby="access-intro-title">
        <span class="eyebrow"><span class="eyebrow__dot" aria-hidden="true"></span> ACESSO À INSTÂNCIA</span>
        <h1 id="access-intro-title">Sua infraestrutura<br>sob <span>controle.</span></h1>
        <p>Acesse o painel para acompanhar backups, conferir arquivos recebidos e identificar equipamentos que precisam de atenção.</p>
        <div class="access-points" aria-label="O que você acompanha no painel">
            <div><span class="access-points__icon" aria-hidden="true">01</span><span><strong>Backups e execuções</strong><small>Histórico e estado de cada tentativa</small></span></div>
            <div><span class="access-points__icon" aria-hidden="true">02</span><span><strong>Saúde dos equipamentos</strong><small>Falhas e alertas em um só lugar</small></span></div>
            <div><span class="access-points__icon" aria-hidden="true">03</span><span><strong>Arquivos disponíveis</strong><small>Consulte os backups recebidos e validados</small></span></div>
            <div><span class="access-points__icon" aria-hidden="true">04</span><span><strong>Notificações de backup</strong><small>Avisos de falhas, rejeições e recuperação</small></span></div>
            <div><span class="access-points__icon" aria-hidden="true">05</span><span><strong>POPs e políticas</strong><small>Equipamentos organizados por local e rotina</small></span></div>
            <div><span class="access-points__icon" aria-hidden="true">06</span><span><strong>Relatórios e auditoria</strong><small>Dados e registros para analisar a operação</small></span></div>
        </div>
    </section>

    <section class="access-card" aria-labelledby="login-title">
        <div class="access-card__top"><span class="access-card__eyebrow">ÁREA RESTRITA</span><span class="access-card__mark"><x-icon name="key" /></span></div>
        <h2 id="login-title">Entrar no painel</h2>
        <p class="access-card__description">Use as credenciais da sua instalação.</p>
        @if (session('success')) <p class="access-message access-message--success" role="status">{{ session('success') }}</p> @endif
        <form method="POST" action="{{ route('login.store') }}" id="access-form">
            @csrf
            <div class="access-field">
                <label for="email">Usuário ou e-mail</label>
                <input id="email" name="email" type="text" value="{{ old('email') }}" placeholder="Digite seu usuário ou e-mail" autocomplete="username" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @error('email') aria-describedby="login-email-error" @enderror required autofocus>
                @error('email') <span class="access-error" id="login-email-error">{{ $message }}</span> @enderror
            </div>
            <div class="access-field">
                <label for="password">Senha</label>
                <div class="access-password">
                    <input id="password" name="password" type="password" placeholder="Digite sua senha" autocomplete="current-password" @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror required>
                    <button type="button" id="password-toggle" aria-label="Mostrar senha" aria-pressed="false" title="Mostrar ou ocultar senha">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
                    </button>
                </div>
                @error('password') <span class="access-error" id="login-password-error">{{ $message }}</span> @enderror
            </div>
            <button type="submit" class="button access-submit"><span>Entrar</span><span aria-hidden="true">→</span></button>
        </form>
        <div class="access-card__foot"><x-icon name="shield" /> Acesso protegido à sua instância</div>
    </section>
</main>

<footer class="site-footer"><div class="wrap"><span>Backup Manager <span class="site-footer__separator" aria-hidden="true">·</span> Desenvolvido por Trevizam Network</span><a href="{{ route('home') }}">Página principal <span aria-hidden="true">↗</span></a></div></footer>
<script>
(() => {
    const form = document.getElementById('access-form');
    const password = document.getElementById('password');
    const toggle = document.getElementById('password-toggle');
    toggle.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-label', visible ? 'Ocultar senha' : 'Mostrar senha');
        toggle.setAttribute('aria-pressed', String(visible));
    });
    form.addEventListener('submit', event => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';
        requestAnimationFrame(() => {
            const button = form.querySelector('.access-submit');
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.querySelector('span:first-child').textContent = 'Entrando…';
        });
    });
})();
</script>
</body>
</html>
