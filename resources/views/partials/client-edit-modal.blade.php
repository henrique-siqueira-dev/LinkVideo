{{-- Janela "Editar cliente". Precisa estar dentro de x-data com "editing". --}}
@php $financeVisible = \App\Support\Finance::visible(); @endphp
<div x-cloak x-show="editing" x-transition.opacity @keydown.escape.window="editing = null"
     class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-6" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-black/75 backdrop-blur-sm" @click="editing = null"></div>
    <template x-if="editing">
        <form method="POST" :action="editing.action" class="relative max-h-full w-full max-w-lg overflow-y-auto rounded-t-2xl border border-ink-700 bg-ink-900 p-5 shadow-2xl shadow-black sm:rounded-2xl sm:p-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="_link_id" :value="editing.id">

            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-white">Editar cliente</h2>
                <button type="button" @click="editing = null" class="grid size-9 place-items-center rounded-lg text-zinc-400 hover:bg-ink-800 hover:text-white" aria-label="Fechar">
                    <x-icon name="x" class="size-5" />
                </button>
            </div>

            <div class="mt-4 space-y-4">
                <div>
                    <label class="field-label" for="edit_name">Nome do cliente</label>
                    <input id="edit_name" name="client_name" x-model="editing.client_name" required maxlength="120" class="field-input">
                    @error('client_name', 'edit') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="edit_phone">WhatsApp</label>
                        <input id="edit_phone" name="client_phone" x-model="editing.client_phone" maxlength="25" inputmode="tel" class="field-input" placeholder="(11) 98765-4321">
                        @error('client_phone', 'edit') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label" for="edit_price">Valor pago (R$)</label>
                        <input id="edit_price" name="price" x-model="editing.price" data-money inputmode="numeric" maxlength="15" class="field-input"
                               placeholder="{{ $financeVisible ? '0,00' : 'oculto · em branco mantém' }}">
                        @error('price', 'edit') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="field-label" for="edit_notes">Observação</label>
                    <input id="edit_notes" name="notes" x-model="editing.notes" maxlength="500" class="field-input">
                    @error('notes', 'edit') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-start gap-3 rounded-xl border border-amber-400/25 bg-amber-400/10 p-3.5 text-sm text-amber-100">
                    <input type="checkbox" name="new_link" value="1" x-model="editing.new_link" class="mt-0.5 size-4 accent-brand-600">
                    <span>
                        <strong>Gerar um link novo</strong> para este cliente.
                        <span class="block text-xs text-amber-100/70">O link atual para de funcionar e o aparelho é liberado. Use se o link foi repassado.</span>
                    </span>
                </label>
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <button type="button" @click="editing = null" class="btn btn-secondary">Cancelar</button>
                <button type="submit" class="btn btn-primary"><x-icon name="check" class="size-4" /> Salvar</button>
            </div>
        </form>
    </template>
</div>
