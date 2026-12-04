@extends('layouts.rotulonutri')

@section('title', 'Painel Administrativo — RótuloNutri')
@section('breadcrumb', 'Sistema Interno › Administração')
@section('heading', 'Painel Administrativo')
@section('subheading', 'Gestão de acessos da equipe, geração de links de convite e visão geral das rotulagens')

@section('content')
<div class="flex flex-col gap-6">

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

    @if (session('generated_invite'))
        @php $inv = session('generated_invite'); @endphp
        <div class="rounded-2xl border border-emerald-300 bg-emerald-50 p-5 flex flex-col gap-3" role="status">
            <div>
                <p class="text-sm font-semibold text-emerald-950">Link de convite gerado com sucesso!</p>
                <p class="text-xs text-emerald-900 mt-0.5">
                    Envie este link único para <strong>{{ $inv['email'] }}</strong> ({{ $inv['role'] === 'ADMIN' ? 'Administrador' : 'Membro' }} · válido até {{ $inv['expires_at'] }}). Por segurança, o link completo é exibido apenas agora.
                </p>
            </div>
            <div class="flex flex-col sm:flex-row gap-2">
                <input id="generated-invite-url"
                       type="text"
                       readonly
                       value="{{ $inv['url'] }}"
                       class="flex-1 rounded-xl bg-white border border-emerald-300 px-3.5 py-2 text-xs font-mono text-rn-ink">
                <button type="button"
                        id="copy-invite-url-btn"
                        onclick="navigator.clipboard.writeText(document.getElementById('generated-invite-url').value).then(() => { this.textContent = 'Copiado!'; setTimeout(() => this.textContent = 'Copiar link', 1800); })"
                        class="rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-xs font-semibold px-4 py-2 cursor-pointer shrink-0">
                    Copiar link
                </button>
            </div>
        </div>
    @endif

    {{-- Métricas gerais --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-rn-surface border border-rn-border rounded-2xl p-4 shadow-xs">
            <p class="text-xs text-rn-muted">Usuários ativos</p>
            <p class="text-2xl font-semibold text-rn-ink mt-1 tabular-nums">{{ $stats['active_users'] }} <span class="text-xs font-normal text-rn-muted">/ {{ $stats['total_users'] }}</span></p>
        </div>
        <div class="bg-rn-surface border border-rn-border rounded-2xl p-4 shadow-xs">
            <p class="text-xs text-rn-muted">Convites pendentes</p>
            <p class="text-2xl font-semibold text-rn-ink mt-1 tabular-nums">{{ $stats['pending_invitations'] }}</p>
        </div>
        <div class="bg-rn-surface border border-rn-border rounded-2xl p-4 shadow-xs">
            <p class="text-xs text-rn-muted">Receitas cadastradas</p>
            <p class="text-2xl font-semibold text-rn-ink mt-1 tabular-nums">{{ $stats['recipes_count'] }}</p>
        </div>
        <div class="bg-rn-surface border border-rn-border rounded-2xl p-4 shadow-xs">
            <p class="text-xs text-rn-muted">Rótulos definitivos</p>
            <p class="text-2xl font-semibold text-rn-primary mt-1 tabular-nums">{{ $stats['ready_labels_count'] }} <span class="text-xs font-normal text-rn-muted">({{ $stats['draft_labels_count'] }} rascunhos)</span></p>
        </div>
    </div>

    {{-- Gerar link de convite --}}
    <section aria-labelledby="invite-heading" class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <div>
            <h2 id="invite-heading" class="text-base font-semibold text-rn-ink">Convidar novo membro da equipe</h2>
            <p class="text-xs text-rn-muted mt-0.5">
                O cadastro aberto fica bloqueado após o primeiro acesso. Gere um link único vinculado ao e-mail do convidado para liberar a criação de conta.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.invitations.store') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            @csrf
            <div class="md:col-span-2 flex flex-col gap-1">
                <label for="invite-email" class="text-xs font-medium text-rn-ink">E-mail do convidado *</label>
                <input id="invite-email"
                       name="email"
                       type="email"
                       required
                       value="{{ old('email') }}"
                       placeholder="consultor@empresa.com.br"
                       class="rounded-xl bg-rn-input border border-rn-border px-3.5 py-2 text-xs text-rn-ink">
            </div>

            <div class="flex flex-col gap-1">
                <label for="invite-role" class="text-xs font-medium text-rn-ink">Papel</label>
                <select id="invite-role" name="role" class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                    <option value="MEMBER" selected>Membro da equipe</option>
                    <option value="ADMIN">Administrador</option>
                </select>
            </div>

            <div class="flex flex-col gap-1">
                <label for="invite-days" class="text-xs font-medium text-rn-ink">Validade do link</label>
                <select id="invite-days" name="expires_in_days" class="rounded-xl bg-rn-input border border-rn-border px-3 py-2 text-xs text-rn-ink">
                    <option value="1">24 horas</option>
                    <option value="7" selected>7 dias</option>
                    <option value="30">30 dias</option>
                </select>
            </div>

            <div class="md:col-span-4 flex justify-end pt-1">
                <button type="submit"
                        class="rounded-xl bg-rn-primary hover:bg-rn-primary-hover text-white text-xs font-semibold px-5 py-2.5 transition-colors cursor-pointer">
                    Gerar link de convite
                </button>
            </div>
        </form>
    </section>

    {{-- Gestão de usuários --}}
    <section aria-labelledby="users-heading" class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <h2 id="users-heading" class="text-base font-semibold text-rn-ink">Usuários cadastrados</h2>

        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead>
                <tr class="border-b border-rn-border text-left text-rn-muted">
                    <th class="py-2 pr-3 font-semibold">Nome</th>
                    <th class="py-2 pr-3 font-semibold">E-mail</th>
                    <th class="py-2 pr-3 font-semibold">Papel</th>
                    <th class="py-2 pr-3 font-semibold">Status</th>
                    <th class="py-2 pr-3 font-semibold">Último acesso</th>
                    <th class="py-2 text-right font-semibold">Ações</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-rn-border/70">
                @foreach ($users as $u)
                    <tr>
                        <td class="py-2.5 pr-3 font-medium text-rn-ink">
                            {{ $u->name }}
                            @if ((int) $u->id === (int) auth()->id())
                                <span class="ml-1 text-[10px] text-rn-muted">(você)</span>
                            @endif
                        </td>
                        <td class="py-2.5 pr-3 text-rn-muted">{{ $u->email }}</td>
                        <td class="py-2.5 pr-3">
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $u->isAdmin() ? 'bg-rn-surface-soft border border-rn-border-strong/40 text-rn-primary' : 'bg-slate-100 text-slate-700' }}">
                                {{ $u->isAdmin() ? 'Administrador' : 'Membro' }}
                            </span>
                        </td>
                        <td class="py-2.5 pr-3">
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $u->isActive() ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-rn-danger border border-red-200' }}">
                                {{ $u->isActive() ? 'Ativo' : 'Desativado' }}
                            </span>
                        </td>
                        <td class="py-2.5 pr-3 text-rn-muted tabular-nums">
                            {{ $u->last_login_at ? $u->last_login_at->format('d/m/Y H:i') : '—' }}
                        </td>
                        <td class="py-2.5 text-right">
                            @if ((int) $u->id !== (int) auth()->id())
                                <div class="inline-flex items-center gap-2">
                                    <form method="POST" action="{{ route('admin.users.update-role', ['user' => $u->id]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="role" value="{{ $u->isAdmin() ? 'MEMBER' : 'ADMIN' }}">
                                        <button type="submit"
                                                class="rounded-lg border border-rn-border px-2.5 py-1 text-[11px] font-medium text-rn-ink hover:bg-rn-surface-soft cursor-pointer">
                                            {{ $u->isAdmin() ? 'Tornar membro' : 'Promover a admin' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.toggle-status', ['user' => $u->id]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="rounded-lg border px-2.5 py-1 text-[11px] font-medium cursor-pointer {{ $u->isActive() ? 'border-rn-danger/30 text-rn-danger hover:bg-red-50' : 'border-emerald-300 text-emerald-800 hover:bg-emerald-50' }}">
                                            {{ $u->isActive() ? 'Desativar' : 'Reativar' }}
                                        </button>
                                    </form>
                                </div>
                            @else
                                <span class="text-[11px] text-rn-muted">Conta atual</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Histórico de convites --}}
    <section aria-labelledby="invitations-list-heading" class="bg-rn-surface border border-rn-border rounded-2xl p-6 shadow-xs flex flex-col gap-4">
        <h2 id="invitations-list-heading" class="text-base font-semibold text-rn-ink">Convites emitidos</h2>

        @if ($invitations->isEmpty())
            <p class="text-xs text-rn-muted">Nenhum convite emitido até o momento.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-xs border-collapse">
                    <thead>
                    <tr class="border-b border-rn-border text-left text-rn-muted">
                        <th class="py-2 pr-3 font-semibold">E-mail</th>
                        <th class="py-2 pr-3 font-semibold">Papel</th>
                        <th class="py-2 pr-3 font-semibold">Status</th>
                        <th class="py-2 pr-3 font-semibold">Convidado por</th>
                        <th class="py-2 pr-3 font-semibold">Expira em</th>
                        <th class="py-2 text-right font-semibold">Ação</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-rn-border/70">
                    @foreach ($invitations as $inv)
                        @php
                            $st = $inv->status();
                            $badgeMap = [
                                'PENDING' => ['Pendente', 'bg-amber-50 text-amber-900 border-amber-300'],
                                'ACCEPTED' => ['Aceito', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                                'REVOKED' => ['Revogado', 'bg-red-50 text-rn-danger border-red-200'],
                                'EXPIRED' => ['Expirado', 'bg-slate-100 text-slate-600 border-slate-300'],
                            ];
                            [$lbl, $cls] = $badgeMap[$st];
                        @endphp
                        <tr>
                            <td class="py-2.5 pr-3 font-medium text-rn-ink">{{ $inv->email }}</td>
                            <td class="py-2.5 pr-3 text-rn-muted">{{ $inv->role === 'ADMIN' ? 'Administrador' : 'Membro' }}</td>
                            <td class="py-2.5 pr-3">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold {{ $cls }}">
                                    {{ $lbl }}
                                </span>
                            </td>
                            <td class="py-2.5 pr-3 text-rn-muted">{{ $inv->invitedBy?->name ?? '—' }}</td>
                            <td class="py-2.5 pr-3 text-rn-muted tabular-nums">{{ $inv->expires_at->format('d/m/Y H:i') }}</td>
                            <td class="py-2.5 text-right">
                                @if ($st === 'PENDING')
                                    <form method="POST" action="{{ route('admin.invitations.revoke', ['invitation' => $inv->id]) }}">
                                        @csrf
                                        <button type="submit"
                                                class="rounded-lg border border-rn-danger/30 text-rn-danger hover:bg-red-50 px-2.5 py-1 text-[11px] font-medium cursor-pointer">
                                            Revogar
                                        </button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-rn-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
