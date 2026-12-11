@extends('layout')
@section('content')
<div class="heading"><div><span class="eyebrow">ASISTENTE DE BÚSQUEDA</span><h1>Chatbot con IA</h1><p>GPT-5.4 mini interpreta la búsqueda. SoloDiscos obtiene precios y disponibilidad de su catálogo.</p></div></div>
<div class="panel"><h2>Uso de este mes</h2><p>{{ number_format($usage->requests??0,0,'.',',') }} consultas · consumo estimado/reservado: US$ {{ number_format(($usage->cost_micro??0)/1000000,4,'.',',') }}</p><p>Las solicitudes con error conservan una reserva de US$ 0,02 por posible consumo. El valor definitivo y los impuestos se consultan en OpenAI. El límite es propio de SoloDiscos y solo controla este asistente.</p></div>
<form class="panel form-grid" method="post" action="{{ route('admin.chatbot.save') }}">@csrf @method('PUT')
<label>Estado<select name="enabled"><option value="0" @selected(!old('enabled',$settings->enabled))>Desactivado</option><option value="1" @selected(old('enabled',$settings->enabled))>Activado</option></select></label>
<label>Clave API de OpenAI<input type="password" name="api_key" autocomplete="new-password" maxlength="500" placeholder="{{ $settings->api_key?'Clave guardada; deja vacío para conservarla':'sk-…' }}"><small>Se guarda cifrada. Nunca se muestra al público ni se vuelve a rellenar.</small></label>
<label>Presupuesto mensual de IA (US$)<input type="number" name="monthly_budget" min="1" max="1000" step="0.01" required value="{{ old('monthly_budget',$settings->monthly_budget_cents/100) }}"></label>
<label>Máximo de consultas por día<input type="number" name="daily_limit" min="1" max="10000" required value="{{ old('daily_limit',$settings->daily_limit) }}"></label>
<label><span><input type="checkbox" name="remove_key" value="1"> Eliminar la clave guardada</span></label><div class="full"><button class="button">Guardar configuración</button></div>
</form>
<p>Necesitas una clave y facturación habilitada en tu cuenta de API de OpenAI. El asistente no usa tu sesión de ChatGPT. Se recomienda una clave exclusiva del proyecto SoloDiscos y límites adicionales en OpenAI. No pegues claves en el chat.</p>
@endsection
