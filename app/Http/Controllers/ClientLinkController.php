<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\ClientLink;
use App\Models\Video;
use App\Support\Finance;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Clientes de cada vídeo: cada cliente cadastrado recebe o seu link único. */
class ClientLinkController extends Controller
{
    public function index(Request $request, Video $video): View
    {
        $search = trim((string) $request->query('q'));

        $clients = $video->clientLinks()
            ->with('creator')
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('client_name', 'like', "%{$search}%")
                ->orWhere('client_phone', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%")))
            ->latest()
            ->paginate(30)
            ->withQueryString();
        $clients->getCollection()->each->setRelation('video', $video);

        $created = $request->session()->has('created_link')
            ? $video->clientLinks()->find($request->session()->get('created_link'))?->setRelation('video', $video)
            : null;

        return view('videos.clients', [
            'video' => $video,
            'clients' => $clients,
            'search' => $search,
            'totals' => [
                'all' => $video->clientLinks()->count(),
                'in_use' => $video->clientLinks()->whereNotNull('device_hash')->count(),
                'revenue' => (int) $video->clientLinks()->sum('price_cents'),
            ],
            'created' => $created,
        ]);
    }

    public function store(Request $request, Video $video): RedirectResponse
    {
        $data = $this->validated($request);
        // Sem valor informado (ou com valores ocultos), usa o valor do vídeo.
        $data['price_cents'] = Money::parse($data['price'] ?? null) ?? $video->price_cents;
        unset($data['price']);

        $link = ClientLink::generateFor($video, $request->user(), $data);
        ActivityLog::record('client.created', "Cadastrou o cliente {$link->client_name} e gerou o link do vídeo “{$video->title}”", $link);

        return redirect()->route('videos.clients.index', $video)
            ->with('created_link', $link->id)
            ->with('success', "Cliente {$link->client_name} cadastrado e link gerado.");
    }

    public function update(Request $request, ClientLink $link): RedirectResponse
    {
        $data = $this->validated($request, 'edit');
        if (filled($data['price'] ?? null) || Finance::visible()) {
            $data['price_cents'] = Money::parse($data['price'] ?? null);
        }
        unset($data['price']);
        $link->fill($data);

        if ($request->boolean('new_link')) {
            $link->regenerate();
        }

        $link->save();
        ActivityLog::record('client.updated', "Editou o cliente {$link->client_name} (“{$link->video->title}”)"
            .($request->boolean('new_link') ? ' e gerou um link novo' : ''), $link);

        return back()->with('success', $request->boolean('new_link')
            ? "Novo link gerado para {$link->client_name}. O link anterior não funciona mais."
            : "Dados de {$link->client_name} atualizados.");
    }

    public function release(ClientLink $link): RedirectResponse
    {
        $link->release();
        ActivityLog::record('client.released', "Liberou o aparelho do cliente {$link->client_name} (“{$link->video->title}”)", $link);

        return back()->with('success', "Aparelho liberado: o link de {$link->client_name} pode ser aberto de novo.");
    }

    public function destroy(ClientLink $link): RedirectResponse
    {
        $link->delete();
        ActivityLog::record('client.deleted', "Excluiu o cliente {$link->client_name} do vídeo “{$link->video->title}”", $link);

        return back()->with('success', "Cliente {$link->client_name} excluído. O link dele não funciona mais.");
    }

    private function validated(Request $request, string $bag = 'default'): array
    {
        return static::validateClient($request, $bag);
    }

    /** Regras do cadastro de cliente (usadas também na página geral de clientes). */
    public static function validateClient(Request $request, string $bag = 'default'): array
    {
        return $request->validateWithBag($bag, [
            'client_name' => ['required', 'string', 'max:120'],
            'client_phone' => ['nullable', 'string', 'max:25', 'regex:/^[\d\s()+\-.]*$/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'price' => ['nullable', 'string', 'max:20', 'regex:/^(R\$\s*)?[\d.]+(,\d{1,2})?$/'],
        ], [
            'client_phone.regex' => 'Informe o WhatsApp só com números (ex.: 11 98765-4321).',
            'price.regex' => 'Informe o valor em reais (ex.: 49,90).',
        ], [
            'price' => 'valor',
            'client_name' => 'nome do cliente',
            'client_phone' => 'WhatsApp',
            'notes' => 'observação',
        ]);
    }
}
