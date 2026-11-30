@extends('layouts.auth')

@section('title', 'Aceitar Convite — RótuloNutri')

@section('content')
    @if (! $isValid)
        <div class="flex flex-col gap-3 text-center py-2">
            <h1 class="text-lg font-semibold text-rn-ink">Link de convite indisponível</h1>
            <p class="text-xs text-rn-muted leading-relaxed">
                Este link de convite é inválido, já foi utilizado, foi revogado ou expirou. Solicite um novo link ao administrador do sistema.
            </p>
            <a href="{{ route('login') }}"
               class="mt-2 inline-flex justify-center rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-xs font-semibold px-5 py-2.5">
                Ir para o login
            </a>
        </div>
    @else
        <div>
            <span class="inline-flex items-center rounded-full bg-rn-surface-soft border border-rn-border-strong/40 px-2.5 py-0.5 text-[11px] font-semibold text-rn-primary mb-2">
                Convite {{ $invitation->role === 'ADMIN' ? 'de Administrador' : 'de Membro da Equipe' }}
            </span>
            <h1 class="text-xl font-semibold text-rn-ink">Concluir cadastro</h1>
            <p class="text-xs text-rn-muted mt-1 leading-relaxed">
                Você foi convidado(a) por <strong class="text-rn-ink">{{ $invitation->invitedBy?->name ?? 'Administrador' }}</strong> para acessar o RótuloNutri.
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
              action="{{ route('invitations.store', ['token' => $token]) }}"
              onsubmit="const b = this.querySelector('button[type=submit]'); if (b) { b.disabled = true; b.textContent = 'Criando conta...'; }"
              class="flex flex-col gap-4">
            @csrf

            <div class="flex flex-col gap-1.5">
                <label class="text-xs font-medium text-rn-ink">E-mail convidado</label>
                <input type="email"
                       value="{{ $invitation->email }}"
                       disabled
                       class="w-full rounded-xl bg-rn-surface-soft border border-rn-border px-3.5 py-2.5 text-sm text-rn-muted">
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="name" class="text-xs font-medium text-rn-ink">Seu nome completo</label>
                <input id="name"
                       name="name"
                       type="text"
                       value="{{ old('name') }}"
                       required
                       autofocus
                       autocomplete="name"
                       class="w-full rounded-xl bg-rn-input border border-rn-border px-3.5 py-2.5 text-sm text-rn-ink focus:outline-none focus:border-rn-border-strong">
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="password" class="text-xs font-medium text-rn-ink">Criar senha (mínimo 8 caracteres)</label>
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
                Criar minha conta e entrar
            </button>
        </form>
    @endif
@endsection
