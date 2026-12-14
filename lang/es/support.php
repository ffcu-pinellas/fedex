<?php

/*
| Copy del chat de soporte y del formulario de contacto (Español).
| Lo usan resources/views/public/support.blade.php, el widget support-chat.js,
| el formulario de contacto de la búsqueda de soporte y el correo del chat.
*/

return [
    'chat' => [
        'heading' => 'Chatea con soporte',
        'badge' => 'Chat en vivo',
        'promise' => 'Estás chateando con soporte de FedEx — normalmente respondemos en :hours horas.',
        'promise_short' => 'Normalmente respondemos en :hours horas.',
        'empty' => 'Inicia la conversación abajo. Cuéntanos qué pasó e incluye tu número de rastreo si lo tienes.',
        'name' => 'Tu nombre',
        'email' => 'Correo electrónico',
        'identity_hint' => 'Para poder responderte, dinos tu nombre y correo electrónico.',
        'placeholder' => 'Escribe tu mensaje…',
        'send' => 'Enviar',
        'sending' => 'Enviando…',
        'you' => 'Tú',
        'support_agent' => 'Soporte FedEx',
        'system' => 'Soporte',
        'closed' => 'Esta conversación está cerrada. Envía un mensaje nuevo para reabrirla.',
        'note' => 'Las respuestas aparecen aquí y por correo. ¿Necesitas adjuntar fotos o documentos? Envía también un ticket de soporte.',
        'error' => 'Algo salió mal al enviar. Inténtalo de nuevo o usa el formulario de contacto.',
        'error_identity' => 'Agrega tu nombre y correo electrónico para poder responderte.',
        'loading' => 'Cargando tu conversación…',
        'no_js' => 'El chat necesita JavaScript. Usa el formulario de contacto o escríbenos por correo.',
        'assistant_fallback' => 'Chatea con nuestro equipo de soporte en la <a href="/portal/support#support-chat">página de soporte</a>.',
        'open' => 'Chatea con soporte',
        'back_to_assistant' => 'Volver al asistente',
    ],
    'contact' => [
        'heading' => 'Contacta a soporte',
        'send_message' => 'Envíanos un mensaje',
        'intro' => 'Envíanos los detalles y abriremos un ticket de soporte para ti. Normalmente respondemos en :hours horas.',
        'subject_ticket' => 'Solicitud de soporte sobre el ticket :ref',
        'subject_tracking' => 'Ayuda con el rastreo :tracking',
        'subject_default' => 'Solicitud de soporte: :query',
        'name' => 'Tu nombre',
        'email' => 'Correo electrónico',
        'subject' => 'Asunto',
        'tracking' => 'Número de rastreo (opcional)',
        'message' => '¿En qué te podemos ayudar?',
        'message_placeholder' => 'Cuéntanos qué pasó…',
        'submit' => 'Enviar a soporte',
        'submitting' => 'Enviando…',
        'success_title' => 'Mensaje enviado — ¡gracias!',
        'success' => 'Recibimos tu solicitud de soporte :reference. Te responderemos a :email en :hours horas.',
        'reference' => 'Referencia: :reference',
        'error' => 'No pudimos enviar tu mensaje. Revisa los campos e inténtalo de nuevo.',
        'from_lookup' => 'No encontramos una coincidencia para :query. Envíanos un mensaje abajo y te ayudaremos.',
    ],
];
