<?php

/*
|--------------------------------------------------------------------------
| Ship-ops — Español
|--------------------------------------------------------------------------
| Edición de POD (eliminar por archivo, eliminar todo, vista previa pública) e
| invalidación / restauración de números de rastreo.
*/

return [
    'pod' => [
        'current_photo' => 'Foto de entrega actual',
        'current_signature' => 'Firma actual',
        'replace_photo_hint' => 'Subir una foto nueva reemplaza la actual.',
        'replace_signature_hint' => 'Subir una firma nueva reemplaza la actual.',
        'remove_photo_button' => 'Eliminar foto',
        'remove_signature_button' => 'Eliminar firma',
        'remove_photo_confirm' => '¿Eliminar la foto de entrega? El archivo guardado se borra; la firma y los demás datos de la prueba se conservan.',
        'remove_signature_confirm' => '¿Eliminar la imagen de la firma? El archivo guardado se borra; la foto de entrega y los demás datos de la prueba se conservan.',
        'remove_photo_hint' => 'Elimina solo la foto de entrega. La firma, la ubicación, el firmante y las fechas se conservan.',
        'remove_signature_hint' => 'Elimina solo la imagen de la firma. La foto de entrega, la ubicación, el firmante y las fechas se conservan.',
        'remove_all_button' => 'Eliminar toda la prueba',
        'remove_all_confirm' => '¿Eliminar toda la prueba de entrega de :tracking? Se borran la foto de entrega, la firma, la ubicación, el firmante y las fechas de prueba/entrega. El estado del envío y el historial de rastreo no cambian.',
        'remove_all_hint' => 'Borra la foto, la firma, la ubicación, el firmante, la fecha de prueba y la fecha de entrega. El estado del envío no cambia (por ejemplo, Entregado sigue siendo Entregado) y el historial de rastreo se conserva.',
        'remove_all_title' => 'Eliminar prueba',
        'flash_removed_all' => 'Se eliminó toda la prueba de entrega de :tracking. El estado del envío no cambió.',
        'flash_nothing_to_remove' => 'No hay prueba de entrega registrada para :tracking.',
        'preview_public_photo' => 'Vista previa pública de la foto POD',
        'preview_public_signature' => 'Vista previa pública de la firma POD',
        'public_preview_hint' => 'Los enlaces públicos de prueba solo funcionan cuando el estado del envío es Entregado; hasta entonces devuelven no encontrado.',
        'upload_not_delivered_note' => 'Se puede subir la prueba antes de que el envío esté marcado como Entregado. Subir la prueba no cambia el estado del envío: cámbialo a Entregado en la página Editar envío cuando la entrega esté completa.',
        'remove_section_note' => 'Cada botón de eliminar solo afecta a su propio elemento. Usa Eliminar toda la prueba para borrar todos los datos de prueba a la vez.',
    ],

    'invalidation' => [
        'title' => 'Control de rastreo',
        'intro' => 'Invalida un número de rastreo y su envío para ocultarlo del rastreo público sin borrar el envío, sus eventos ni su prueba de entrega. Restaurar lo devuelve.',
        'active' => 'Activo',
        'invalidated_badge' => 'Invalidado',
        'status_summary' => 'Estado del envío: :status · Número de rastreo: :tracking',
        'invalidated_notice' => 'Este número de rastreo y su envío están invalidados. El rastreo público devuelve no encontrado mientras estén invalidados.',
        'invalidated_at' => 'Invalidado el',
        'reason' => 'Motivo',
        'reason_optional' => 'Motivo (opcional)',
        'reason_placeholder' => 'p. ej. Reserva duplicada, etiqueta anulada, verificación antifraude',
        'no_reason' => 'Sin motivo registrado',
        'invalidate_button' => 'Invalidar rastreo y envío',
        'invalidate_confirm' => '¿Invalidar el número de rastreo :tracking y su envío? El rastreo público devolverá no encontrado, el estado del envío pasa a Cancelado y la prueba de entrega se conserva.',
        'invalidate_hint' => 'Marca el número de rastreo como inválido y pone el envío en Cancelado. Se conservan la prueba de entrega, la fecha de entrega y el historial de rastreo. La acción se audita como shipment.invalidated.',
        'restore_button' => 'Restaurar rastreo y envío',
        'restore_confirm' => '¿Restaurar el número de rastreo :tracking? El envío vuelve a Etiqueta creada y el número de rastreo vuelve a estar activo.',
        'restore_hint' => 'Borra la invalidación, devuelve el envío a Etiqueta creada y reactiva el número de rastreo (asignado si está vinculado a un envío, disponible si es del grupo). Se audita como shipment.restored.',
        'flash_invalidated' => 'Se invalidaron el número de rastreo :tracking y su envío. El rastreo público ahora devuelve no encontrado.',
        'flash_already_invalidated' => 'El número de rastreo :tracking ya estaba invalidado; no se cambió nada.',
        'flash_restored' => 'Se restauró el número de rastreo :tracking. El envío vuelve a Etiqueta creada.',
        'flash_not_invalidated' => 'El número de rastreo :tracking no estaba invalidado; no se cambió nada.',
        'flash_tracking_invalidated_shipment' => 'Se invalidó el número de rastreo :tracking y su envío ahora está :shipment_status.',
        'flash_tracking_invalidated' => 'El número de rastreo :tracking es inválido y ya no se rastrea públicamente.',
        'flash_tracking_not_found' => 'No se pudo invalidar el número de rastreo :tracking.',
        'flash_tracking_reactivated' => 'Se reactivó el número de rastreo :tracking.',
        'flash_tracking_not_invalidated' => 'El número de rastreo :tracking no estaba invalidado; no se cambió nada.',
        'list_reason_placeholder' => 'Motivo (obligatorio)',
        'list_invalidate_confirm' => '¿Invalidar este número de rastreo y su envío? El rastreo público devolverá no encontrado.',
        'list_reactivate_confirm' => '¿Reactivar este número de rastreo? Si está vinculado a un envío, el envío vuelve a Etiqueta creada y se borra la invalidación.',
    ],
];
