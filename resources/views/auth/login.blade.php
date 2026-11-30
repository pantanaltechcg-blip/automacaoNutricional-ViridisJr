@extends('layouts.auth')

@section('title', 'Entrar — RótuloNutri')

@section('content')
    <div>
        <h1 class="text-xl font-semibold text-rn-ink">Acessar o sistema</h1>
        <p class="text-xs text-rn-muted mt-1">Entre com seu e-mail e senha corporativos.</p>
    </div>

    @if (session('status'))
        <div class="rounded-xl border border-rn-border-strong/40 bg-rn-surface-soft px-4 py-3 text-xs text-rn-ink" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rn-danger/30 bg-red-50 px-4 py-3 text-xs text-rn-danger" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="POST"
          action="{{ route('login.store') }}"
          onsubmit="const b = this.querySelector('button[type=submit]'); if (b) { b.disabled = true; b.textContent = 'Entrando...'; }"
          class="flex flex-col gap-4">
        @csrf

        <div class="flex flex-col gap-1.5">
            <label for="email" class="text-xs font-medium text-rn-ink">E-mail</label>
            <input id="email"
                   name="email"
                   type="email"
                   value="{{ old('email') }}"
                   required
                   autofocus
                   autocomplete="email"
                   placeholder="voce@empresa.com.br"
                   class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password" class="text-xs font-medium text-rn-ink">Senha</label>
            <input id="password"
                   name="password"
                   type="password"
                   required
                   autocomplete="current-password"
                   class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
        </div>

        <label class="inline-flex items-center gap-2 text-xs text-rn-muted cursor-pointer">
            <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="accent-rn-primary">
            <span>Manter sessão conectada</span>
        </label>

        <button type="submit"
                class="w-full rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-sm font-semibold py-2.5 transition-colors cursor-pointer">
            Entrar
        </button>
    </form>

    <p class="text-[11px] text-rn-muted text-center border-t border-rn-border pt-4">
        Acesso restrito à equipe interna. Novos cadastros são feitos exclusivamente por link de convite gerado por um administrador.
    </p>
@endsection
