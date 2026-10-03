<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('settings.edit', [
            'template' => Setting::get('whatsapp_template'),
            'defaultTemplate' => Setting::DEFAULTS['whatsapp_template'],
            'financeMinutes' => (int) Setting::get('finance_minutes'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'whatsapp_template' => ['required', 'string', 'max:1000', 'regex:/\{link\}/'],
            'finance_minutes' => ['required', 'integer', 'in:5,15,30,60'],
        ], [
            'whatsapp_template.regex' => 'A mensagem precisa ter {link}, senão o cliente não recebe o link.',
        ], [
            'whatsapp_template' => 'mensagem do WhatsApp',
            'finance_minutes' => 'tempo dos valores visíveis',
        ]);

        Setting::put('whatsapp_template', str_replace("\r\n", "\n", $data['whatsapp_template']));
        Setting::put('finance_minutes', (string) $data['finance_minutes']);
        ActivityLog::record('settings.updated', 'Alterou as configurações (mensagem do WhatsApp / tempo dos valores)');

        return back()->with('success', 'Configurações salvas.');
    }
}
