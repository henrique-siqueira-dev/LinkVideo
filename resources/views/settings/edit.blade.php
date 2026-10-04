<x-layouts.app title="Configurações">
    <h1 class="text-2xl font-bold tracking-tight text-white sm:text-3xl">Configurações</h1>
    <p class="mt-1 text-sm text-zinc-400">Ajustes do sistema. As alterações ficam registradas em Atividades.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <form method="POST" action="{{ route('settings.update') }}" class="card space-y-6 p-5 sm:p-6"
              x-data="{ text: @js(old('whatsapp_template', $template)), sample: { nome: 'Ana', video: 'Amor em Lisboa', link: '{{ url('/assistir') }}/AbC123...', valor: 'R$ 49,90' } }">
            @csrf
            @method('PUT')

            <div>
                <h2 class="font-semibold text-white">Mensagem do WhatsApp</h2>
                <p class="mt-1 text-xs text-zinc-500">
                    Texto enviado junto com o link. Use <code class="text-zinc-300">{nome}</code>, <code class="text-zinc-300">{video}</code>,
                    <code class="text-zinc-300">{link}</code> e <code class="text-zinc-300">{valor}</code>. Sem valor cadastrado, a linha do {valor} sai sozinha.
                </p>
                <textarea name="whatsapp_template" rows="7" maxlength="1000" x-model="text" class="field-input mt-3 font-mono text-xs leading-relaxed"></textarea>
                @error('whatsapp_template') <p class="field-error">{{ $message }}</p> @enderror
                <div class="mt-3 flex items-center justify-between">
                    <p class="text-xs text-zinc-500">Prévia:</p>
                    <button type="button" class="text-xs text-brand-400 hover:underline" @click="text = @js($defaultTemplate)">Restaurar padrão</button>
                </div>
                <div class="mt-1 whitespace-pre-line rounded-xl bg-[#0b3d2e] p-3 text-sm text-emerald-50"
                     x-text="text.replaceAll('{nome}', sample.nome).replaceAll('{video}', sample.video).replaceAll('{link}', sample.link).replaceAll('{valor}', sample.valor)"></div>
            </div>

            <div class="border-t border-ink-700 pt-6">
                <h2 class="font-semibold text-white">WhatsApp de vendas</h2>
                <p class="mt-1 text-xs text-zinc-500">Número do botão “Comprar pelo WhatsApp” na página do link fixo de cada filme.</p>
                <input name="sales_whatsapp" value="{{ old('sales_whatsapp', $salesWhatsapp) }}" maxlength="25" inputmode="tel" class="field-input mt-3 sm:w-64" placeholder="(11) 98765-4321">
                @error('sales_whatsapp') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div x-data="{ sale: @js(old('sale_message_template', $saleTemplate)) }">
                <h2 class="font-semibold text-white">Mensagem pronta da venda</h2>
                <p class="mt-1 text-xs text-zinc-500">
                    Enviada após o pagamento. Use <code class="text-zinc-300">{nome}</code>, <code class="text-zinc-300">{filmes}</code> (lista com os links já com o código),
                    <code class="text-zinc-300">{codigo}</code> e <code class="text-zinc-300">{valor}</code>.
                </p>
                <textarea name="sale_message_template" rows="6" maxlength="1000" x-model="sale" class="field-input mt-3 font-mono text-xs leading-relaxed"></textarea>
                @error('sale_message_template') <p class="field-error">{{ $message }}</p> @enderror
                <div class="mt-2 text-right"><button type="button" class="text-xs text-brand-400 hover:underline" @click="sale = @js($defaultSaleTemplate)">Restaurar padrão</button></div>
            </div>

            <div class="border-t border-ink-700 pt-6">
                <h2 class="font-semibold text-white">Valores financeiros</h2>
                <p class="mt-1 text-xs text-zinc-500">Depois de digitar a senha no olhinho, por quanto tempo os valores ficam visíveis.</p>
                <select name="finance_minutes" class="field-input mt-3 sm:w-56">
                    @foreach ([5, 15, 30, 60] as $minutes)
                        <option value="{{ $minutes }}" @selected((int) old('finance_minutes', $financeMinutes) === $minutes)>{{ $minutes }} minutos</option>
                    @endforeach
                </select>
                @error('finance_minutes') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Salvar configurações</button>
        </form>

        <aside class="space-y-4">
            <div class="card p-5">
                <h2 class="font-semibold text-white">Minha conta</h2>
                <p class="mt-1 text-sm text-zinc-400">Nome, e-mail e senha de acesso.</p>
                <a href="{{ route('members.edit', auth()->user()) }}" class="btn btn-secondary mt-4"><x-icon name="lock" class="size-4" /> Alterar meus dados e senha</a>
            </div>
            <div class="card p-5">
                <h2 class="font-semibold text-white">Usuários e atividades</h2>
                <p class="mt-1 text-sm text-zinc-400">Quem acessa o painel e o registro do que cada um fez.</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('members.index') }}" class="btn btn-secondary"><x-icon name="users" class="size-4" /> Usuários</a>
                    <a href="{{ route('activities.index') }}" class="btn btn-secondary"><x-icon name="clock" class="size-4" /> Atividades</a>
                </div>
            </div>
        </aside>
    </div>
</x-layouts.app>
