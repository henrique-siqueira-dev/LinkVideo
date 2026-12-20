<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\Noxem\NoxemClient;
use App\Support\Noxem\NoxemException;
use App\Support\Noxem\NoxemImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NoxemImportController extends Controller
{
    public function __invoke(Request $request, NoxemImport $import): RedirectResponse
    {
        abort_unless(NoxemClient::enabled(), 404);

        $redirect = redirect()->route('videos.index');

        try {
            $count = $import->run($request->user()->id);
        } catch (NoxemException $e) {
            return $redirect->with('error', $e->getMessage());
        }

        if ($count === 0) {
            return $redirect->with('success', 'Nenhum vídeo novo: tudo o que está pronto na Noxem já aparece nesta lista.');
        }

        $label = $count === 1 ? '1 vídeo importado' : "{$count} vídeos importados";
        ActivityLog::record('video.imported', "{$label} da Noxem Cloud");

        return $redirect->with('success', sprintf(
            '%s da Noxem. Entraram como %s e %s: edite o que for diferente.',
            $label,
            NoxemImport::GENRE->label(),
            NoxemImport::AGE_RATING->label(),
        ));
    }
}
