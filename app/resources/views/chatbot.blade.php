@if(app(\App\Services\AiDiscSearch::class)->ready())
<link rel="stylesheet" href="{{ asset('chatbot.css') }}?v=2"><script src="{{ asset('chatbot.js') }}?v=3" defer></script>
<button type="button" class="disc-chat-launch" aria-haspopup="dialog" aria-controls="disc-chat" aria-expanded="false"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l-2 2v-9.5A8.5 8.5 0 0 1 10.5 4h2a8.5 8.5 0 0 1 8.5 7.5Z"/><path d="M7 12h2m3 0h2m3 0h1"/></svg> Asistente virtual</button>
<dialog id="disc-chat" class="disc-chat" aria-labelledby="disc-chat-title" data-endpoint="{{ route('chat.ask') }}" data-csrf="{{ csrf_token() }}">
<header class="disc-chat-header"><div><strong id="disc-chat-title">Tu asistente de discos</strong><small>SoloDiscos · Encuentra, compara y elige</small></div><button type="button" data-chat-close aria-label="Cerrar asistente">×</button></header>
<div class="disc-chat-content"><div class="disc-chat-welcome"><p>¡Hola! 👋 Te ayudo a encontrar tu próximo disco al mejor precio registrado. ¿Qué artista o álbum tienes en mente?</p></div><p class="disc-chat-privacy">No incluyas datos personales. <a href="{{ route('policies.show','privacidad') }}">Cómo se procesan tus consultas</a></p>
<div class="disc-chat-examples"><button type="button" data-chat-example="Busco vinilos de Soda Stereo por menos de 1500 pesos mexicanos">Soda Stereo hasta $1,500 MXN</button><button type="button" data-chat-example="Busco CDs de Queen">Queen en CD</button></div>
<div data-chat-results role="log" aria-label="Conversación con el asistente" aria-live="polite" aria-busy="false"></div></div>
<form class="disc-chat-form"><label class="sr-only" for="disc-chat-message">Tu mensaje</label><input id="disc-chat-message" name="message" maxlength="600" required autocomplete="off" placeholder="Escribe tu mensaje…"><button type="submit">Enviar</button><button type="button" data-chat-reset>Nueva conversación</button></form>
<p class="disc-chat-note">Precios registrados en MXN + envío. Compras en cada tienda. Puede haber ediciones distintas.</p>
</dialog>
@endif
