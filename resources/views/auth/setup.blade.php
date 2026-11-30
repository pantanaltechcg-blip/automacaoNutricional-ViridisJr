@extends('layouts.auth')

@section('title', 'Primeiro Acesso — RótuloNutri')

@section('content')
    <div>
        <span class="inline-flex items-center rounded-full bg-rn-surface-soft border border-rn-border-strong/40 px-2.5 py-0.5 text-[11px] font-semibold text-rn-primary mb-2">
            Configuração inicial
        </span>
        <h1 class="text-xl font-semibold text-rn-ink">Criar conta do primeiro administrador</h1>
        <p class="text-xs text-rn-muted mt-1 leading-relaxed">
            Como ainda não existe nenhum usuário cadastrado, esta conta terá acesso administrativo total. Após concluir, o cadastro aberto será encerrado e novos membros entrarão somente por link de convite.
        </p>
    </div>

    @if ($errors->any())
        <div class="rounded-xl border border-rn-danger/30 bg-red-50 px-4 py-3 text-xs text-rn-danger" role="alert">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ route('setup.store') }}"
          onsubmit="const b = this.querySelector('button[type=submit]'); if (b) { b.disabled = true; b.textContent = 'Criando conta...'; }"
          class="flex flex-col gap-4">
        @csrf

        <div class="flex flex-col gap-1.5">
            <label for="name" class="text-xs font-medium text-rn-ink">Nome completo</label>
            <input id="name"
                   name="name"
                   type="text"
                   value="{{ old('name') }}"
                   required
                   autofocus
                   autocomplete="name"
                   placeholder="Ex.: Maria Clara Silva"
                   class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="email" class="text-xs font-medium text-rn-ink">E-mail</label>
            <input id="email"
                   name="email"
                   type="email"
                   value="{{ old('email') }}"
                   required
                   autocomplete="email"
                   placeholder="admin@empresa.com.br"
                   class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password" class="text-xs font-medium text-rn-ink">Senha (mínimo 8 caracteres)</label>
            <input id="password"
                   name="password"
                   type="password"
                   required
                   autocomplete="new-password"
                   class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="password_confirmation" class="text-xs font-medium text-rn-ink">Confirmar senha</label>
            <input id="password_confirmation"
                   name="password_confirmation"
                   type="password"
                   required
                   autocomplete="new-password"
                   class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
        </div>

        <button type="submit"
                class="w-full rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-sm font-semibold py-2.5 transition-colors cursor-pointer">
            Criar conta de administrador
        </button>
    </form>
@endsection
