<?php

/*
|--------------------------------------------------------------------------
| Notificaciones de seguimiento (ES)
|--------------------------------------------------------------------------
| Mensajes del formulario público "Avísame", plantillas editables por evento y
| textos de la página de administración. Mismos marcadores que en inglés.
*/

return [
    'events' => [
        'picked_up' => 'Recogido',
        'in_transit' => 'En tránsito',
        'out_for_delivery' => 'En camino',
        'delivered' => 'Entregado',
    ],

    'channels' => [
        'email' => 'Correo electrónico',
        'sms' => 'SMS (mensaje de texto)',
    ],

    'subjects' => [
        'picked_up' => 'Tu paquete fue recogido — {{tracking}}',
        'in_transit' => 'Tu paquete está en tránsito — {{tracking}}',
        'out_for_delivery' => 'Tu paquete está en camino hoy — {{tracking}}',
        'delivered' => 'Tu paquete fue entregado — {{tracking}}',
    ],

    'templates' => [
        'picked_up' => '<p>Hola {{name}}:</p><p>Buenas noticias: tu paquete <strong>{{tracking}}</strong> fue recogido por FedEx y ya está en camino.</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Rastrea tu paquete</a></p>',

        'in_transit' => '<p>Hola {{name}}:</p><p>Tu paquete <strong>{{tracking}}</strong> está en tránsito y avanzando hacia su destino. Te avisaremos cuando salga para entrega.</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Rastrea tu paquete</a></p>',

        'out_for_delivery' => '<p>Hola {{name}}:</p><p>Tu paquete <strong>{{tracking}}</strong> está en camino hoy y se entregará entre {{window_start}} y {{window_end}}.</p><p>Procura que haya alguien disponible para recibirlo. Si no estás en casa, el mensajero dejará una etiqueta con los siguientes pasos.</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Rastrea tu paquete</a></p>',

        'delivered' => '<p>Hola {{name}}:</p><p>Tu paquete <strong>{{tracking}}</strong> fue entregado.{{signed_by_line}}</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Rastrea tu paquete</a></p><p style="margin:18px 0 0;font-size:14px;color:#555555;">¿Algo no salió como esperabas? <a href="{{claims_url}}" style="color:#ff6200;text-decoration:underline;">No recibí este paquete</a> y nuestro equipo lo revisará.</p>',
    ],

    'flash' => [
        'subscribed' => 'Te registraste para recibir actualizaciones',
        'unsubscribed' => 'Cancelamos tu suscripción a las actualizaciones de seguimiento.',
        'disabled' => 'Las actualizaciones de seguimiento no están disponibles por el momento. Inténtalo de nuevo más tarde.',
        'not_found_note' => 'Aún no tenemos detalles de seguimiento para :number. Te avisaremos en cuanto lleguen actualizaciones.',
    ],

    'validation' => [
        'number_required' => 'Ingresa un número de seguimiento.',
        'number_invalid' => 'Ingresa un número de seguimiento válido (solo letras y números).',
        'email_required' => 'Ingresa un correo electrónico para recibir actualizaciones por correo.',
        'email_invalid' => 'Ingresa un correo electrónico válido.',
        'phone_required' => 'Ingresa un número de celular para recibir actualizaciones por mensaje de texto.',
        'phone_invalid' => 'Ingresa un número de celular válido con código de país, por ejemplo +1 901 555 0100.',
        'channels_required' => 'Elige al menos una forma de recibir actualizaciones.',
        'channel_invalid' => 'Elige correo electrónico, SMS o ambos.',
        'events_required' => 'Elige al menos una actualización para recibir.',
        'event_invalid' => 'Elige entre recogido, en tránsito, en camino o entregado.',
    ],

    'email' => [
        'track_cta' => 'Rastrea tu paquete',
        'unsubscribe_note' => 'Recibes este correo porque te suscribiste a las actualizaciones de seguimiento.',
        'unsubscribe_link' => 'Cancelar suscripción',
        'claims_lead' => '¿Algo no salió como esperabas?',
        'claims_prompt' => 'No recibí este paquete',
        'signed_by_line' => 'Firmado por: :name.',
    ],

    'placeholders' => [
        'name' => 'Nombre del destinatario (p. ej. Joseph)',
        'tracking' => 'Número de seguimiento',
        'tracking_url' => 'Enlace a la página de seguimiento (/portal/track?number=…)',
        'claims_url' => 'Enlace de reclamo con el número y motivo precargados',
        'unsubscribe_url' => 'Enlace para cancelar la suscripción (preferencias de notificación para el propietario)',
        'preferences_url' => 'Enlace a preferencias de notificación',
        'window' => 'Ventana de entrega, p. ej. “11 a.m. and 3 p.m.”',
        'window_start' => 'Inicio de la ventana, p. ej. “11 a.m.”',
        'window_end' => 'Fin de la ventana, p. ej. “3 p.m.”',
        'status' => 'Etiqueta de la actualización (Recogido / En tránsito / En camino / Entregado)',
        'event' => 'Igual que status',
        'location' => 'Ubicación del escaneo (si está disponible)',
        'service' => 'Nombre del servicio (si está disponible)',
        'signed_by' => 'Nombre de quien firmó la entrega (solo entregado)',
        'signed_by_line' => 'Frase “Firmado por: …” (solo entregado; vacía en otros casos)',
        'shipment_status' => 'Etiqueta del estado actual del envío',
        'ship_url' => 'Página de envío (/portal/ship)',
        'ship_again_url' => 'Enviar de nuevo (/portal/ship)',
        'support_url' => 'Enlace a soporte',
    ],

    'admin' => [
        'title' => 'Notificaciones de seguimiento',
        'subtitle' => 'Elige qué actualizaciones de seguimiento reciben los clientes, cuándo se envían y qué dicen. Los clientes se suscriben con el formulario “Avísame” en la página de seguimiento.',
        'events_heading' => 'Actualizaciones a enviar',
        'events_help' => 'Cada actualización se envía como máximo una vez por envío, evento, canal y destinatario.',
        'channels_heading' => 'Canales',
        'channels_help' => 'El correo se envía de inmediato. El SMS solo se usa cuando SMS está configurado (Configuración → SMS/Twilio y la función sms_enabled); si no, se omite, nunca se simula.',
        'sms_configured' => 'SMS está configurado y listo para enviar.',
        'sms_not_configured' => 'SMS aún no está configurado, así que las actualizaciones por texto se omitirán hasta configurar Twilio y sms_enabled.',
        'owner_heading' => 'Propietario del envío',
        'owner_label' => 'Enviar también un correo al propietario del envío cuando se envíe una actualización (con el canal de correo activo).',
        'photo_heading' => 'Comprobante de entrega',
        'photo_label' => 'Adjuntar la foto del comprobante de entrega a los correos de entregado cuando exista.',
        'window_heading' => 'Ventana de entrega',
        'window_help' => 'Se muestra como “:window” en el mensaje de “en camino” y está disponible en todas las plantillas como {{window}}.',
        'window_start' => 'Inicio de la ventana (24 h)',
        'window_end' => 'Fin de la ventana (24 h)',
        'window_invalid' => 'Ingresa una hora en formato de 24 horas, por ejemplo 11:00 o 15:00.',
        'window_preview' => 'Vista previa',
        'templates_heading' => 'Plantillas de mensaje',
        'templates_help' => 'Edita el texto de cada actualización en inglés y español. Deja un campo vacío para restaurar el valor predeterminado. El texto plano se convierte en párrafos automáticamente; se permite HTML.',
        'template_en' => 'English',
        'template_es' => 'Español',
        'placeholders_heading' => 'Marcadores',
        'save' => 'Guardar configuración',
        'saved' => 'Configuración de notificaciones de seguimiento guardada.',
        'test_heading' => 'Enviar notificación de prueba',
        'test_help' => 'Envía un mensaje de ejemplo al correo del administrador con la plantilla, ventana y diseño guardados actualmente.',
        'test_event' => 'Actualización',
        'test_locale' => 'Idioma',
        'test_locale_en' => 'English',
        'test_locale_es' => 'Español',
        'test_recipient' => 'Enviar a',
        'test_submit' => 'Enviar notificación de prueba',
        'test_sent' => 'Notificación de prueba enviada a :email.',
        'test_failed' => 'No pudimos enviar la notificación de prueba. Revisa la configuración de correo y el registro de correos.',
        'subscribers_heading' => 'Suscriptores',
        'subscribers_help' => 'Personas que se suscribieron a actualizaciones de un número de seguimiento. Cancelar suscripción detiene los envíos; eliminar borra la fila.',
        'search_placeholder' => 'Número de seguimiento, correo o teléfono',
        'search' => 'Buscar',
        'clear' => 'Limpiar',
        'col_tracking' => 'Número de seguimiento',
        'col_email' => 'Correo',
        'col_phone' => 'Teléfono',
        'col_events' => 'Actualizaciones',
        'col_created' => 'Se suscribió',
        'col_active' => 'Estado',
        'col_actions' => 'Acciones',
        'active_yes' => 'Activo',
        'active_no' => 'Cancelado',
        'unsubscribe' => 'Cancelar suscripción',
        'remove' => 'Eliminar',
        'no_subscribers' => 'Aún no hay suscriptores.',
        'subscribers_empty' => 'Ningún suscriptor coincide con tu búsqueda.',
        'confirm_remove' => '¿Eliminar este suscriptor de forma permanente? No se puede deshacer.',
        'confirm_unsubscribe' => '¿Cancelar la suscripción de este suscriptor? Dejará de recibir actualizaciones.',
        'sub_removed' => 'Suscriptor eliminado.',
        'sub_unsubscribed' => 'Suscripción cancelada.',
    ],
];
