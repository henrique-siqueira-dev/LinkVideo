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
            'salesWhatsapp' => Setting::get('sales_whatsapp'),
            'saleTemplate' => Setting::get('sale_message_template'),
            'defaultSaleTemplate' => Setting::DEFAULTS['sale_message_template'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'whatsapp_template' => ['required', 'string', 'max:1000', 'regex:/\{link\}/'],
            'finance_minutes' => ['required', 'integer', 'in:5,15,30,60'],
            'sales_whatsapp' => ['nullable', 'string', 'max:25', 'regex:/^[\d\s()+\-.]*$/'],
            'sale_message_template' => ['nullable', 'string', 'max:1000'],
        ], [
            'sales_whatsapp.regex' => 'Informe o WhatsApp só com números (ex.: 11 98765-4321).',
            'whatsapp_template.regex' => 'A mensagem precisa ter {link}, senão o cliente não recebe o link.',
        ], [
            'whatsapp_template' => 'mensagem do WhatsApp',
            'finance_minutes' => 'tempo dos valores visíveis',
        ]);

        Setting::put('whatsapp_template', str_replace("\r\n", "\n", $data['whatsapp_template']));
        Setting::put('finance_minutes', (string) $data['finance_minutes']);
        Setting::put('sales_whatsapp', (string) ($data['sales_whatsapp'] ?? ''));
        Setting::put('sale_message_template', str_replace("\r\n", "\n", ($data['sale_message_template'] ?? null) ?: Setting::DEFAULTS['sale_message_template']));
        ActivityLog::record('settings.updated', 'Alterou as configurações (mensagem do WhatsApp / tempo dos valores)');

        return back()->with('success', 'Configurações salvas.');
    }
}
