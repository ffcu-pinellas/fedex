<?php

/*
|--------------------------------------------------------------------------
| Tracking notifications (EN)
|--------------------------------------------------------------------------
| Public "Notify me" flashes/validation, the default editable message
| templates + subjects per event, and the admin control page copy.
| Placeholders in templates/subjects: {{name}}, {{tracking}}, {{tracking_url}},
| {{claims_url}}, {{unsubscribe_url}}, {{window}}, {{window_start}},
| {{window_end}}, {{status}}, {{signed_by}}, {{signed_by_line}}, ...
*/

return [
    'events' => [
        'picked_up' => 'Picked up',
        'in_transit' => 'In transit',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
    ],

    'channels' => [
        'email' => 'Email',
        'sms' => 'SMS (text message)',
    ],

    'subjects' => [
        'picked_up' => 'Your package has been picked up — {{tracking}}',
        'in_transit' => 'Your package is in transit — {{tracking}}',
        'out_for_delivery' => 'Your package is out for delivery today — {{tracking}}',
        'delivered' => 'Your package was delivered — {{tracking}}',
    ],

    'templates' => [
        'picked_up' => '<p>Hello {{name}},</p><p>Good news — your package <strong>{{tracking}}</strong> has been picked up by FedEx and is on its way.</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Track your package</a></p>',

        'in_transit' => '<p>Hello {{name}},</p><p>Your package <strong>{{tracking}}</strong> is in transit and moving toward its destination. We\'ll let you know when it is out for delivery.</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Track your package</a></p>',

        'out_for_delivery' => '<p>Hello {{name}},</p><p>Your package <strong>{{tracking}}</strong> is out for delivery today between {{window}}.</p><p>Please make sure someone is available to receive it. If you\'re not home, the courier will leave a door tag with next steps.</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Track your package</a></p>',

        'delivered' => '<p>Hello {{name}},</p><p>Your package <strong>{{tracking}}</strong> was delivered.{{signed_by_line}}</p><p style="margin:22px 0 8px;"><a href="{{tracking_url}}" class="fdx-btn" style="display:inline-block;background-color:#ff6200;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 22px;border-radius:4px;">Track your package</a></p><p style="margin:18px 0 0;font-size:14px;color:#555555;">Something not right with this delivery? <a href="{{claims_url}}" style="color:#ff6200;text-decoration:underline;">This wasn\'t delivered to me</a> and our team will look into it.</p>',
    ],

    'flash' => [
        'subscribed' => "You're signed up for updates",
        'unsubscribed' => "You've been unsubscribed from tracking updates.",
        'disabled' => 'Tracking updates are temporarily unavailable. Please try again later.',
        'not_found_note' => "We don't have tracking details for :number yet. We'll notify you as soon as updates arrive.",
    ],

    'validation' => [
        'number_required' => 'Enter a tracking number.',
        'number_invalid' => 'Enter a valid tracking number (letters and numbers only).',
        'email_required' => 'Enter an email address to receive email updates.',
        'email_invalid' => 'Enter a valid email address.',
        'phone_required' => 'Enter a mobile number to receive text updates.',
        'phone_invalid' => 'Enter a valid mobile number with country code, for example +1 901 555 0100.',
        'channels_required' => 'Choose at least one way to receive updates.',
        'channel_invalid' => 'Choose email, SMS, or both.',
        'events_required' => 'Choose at least one update to receive.',
        'event_invalid' => 'Choose from picked up, in transit, out for delivery, or delivered.',
    ],

    'email' => [
        'track_cta' => 'Track your package',
        'unsubscribe_note' => "You're receiving this because you signed up for tracking updates.",
        'unsubscribe_link' => 'Unsubscribe',
        'claims_lead' => 'Something not right with this delivery?',
        'claims_prompt' => "This wasn't delivered to me",
        'signed_by_line' => 'Signed for by :name.',
    ],

    'placeholders' => [
        'name' => 'Recipient name (e.g. Joseph)',
        'tracking' => 'Tracking number',
        'tracking_url' => 'Tracking page link (/portal/track?number=…)',
        'claims_url' => 'Claims link prefilled with this tracking number and reason',
        'unsubscribe_url' => 'Unsubscribe link for subscribers (notification preferences for the owner)',
        'preferences_url' => 'Notification preferences link',
        'window' => 'Delivery window, e.g. “11 a.m. and 3 p.m.”',
        'window_start' => 'Window start, e.g. “11 a.m.”',
        'window_end' => 'Window end, e.g. “3 p.m.”',
        'status' => 'Update label (Picked up / In transit / Out for delivery / Delivered)',
        'event' => 'Same as status',
        'location' => 'Scan location (when available)',
        'service' => 'Service name (when available)',
        'signed_by' => 'Signer name from proof of delivery (delivered only)',
        'signed_by_line' => '“Signed for by: …” sentence (delivered only; empty otherwise)',
        'shipment_status' => 'Current shipment status label',
        'ship_url' => 'Ship page (/portal/ship)',
        'ship_again_url' => 'Ship again (/portal/ship)',
        'support_url' => 'Support page link',
    ],

    'admin' => [
        'title' => 'Tracking notifications',
        'subtitle' => 'Choose which tracking updates customers receive, when they are sent and what they say. Customers sign up with the “Notify me” form on the tracking page.',
        'events_heading' => 'Updates to send',
        'events_help' => 'Each update is sent at most once per shipment, event, channel and recipient.',
        'channels_heading' => 'Channels',
        'channels_help' => 'Email sends right away. SMS is only used when SMS is configured (Settings → SMS/Twilio and the sms_enabled feature); otherwise it is skipped, never faked.',
        'sms_configured' => 'SMS is configured and ready to send.',
        'sms_not_configured' => 'SMS is not configured yet, so text updates will be skipped until Twilio settings and sms_enabled are set.',
        'owner_heading' => 'Shipment owner',
        'owner_label' => 'Also email the shipment owner when an update is sent (while the email channel is on).',
        'photo_heading' => 'Proof of delivery',
        'photo_label' => 'Attach the proof-of-delivery photo to delivered emails when one exists.',
        'window_heading' => 'Out-for-delivery window',
        'window_help' => 'Shown as “:window” in the out-for-delivery message and available to every template as {{window}}.',
        'window_start' => 'Window start (24h)',
        'window_end' => 'Window end (24h)',
        'window_invalid' => 'Enter a time in 24-hour format, for example 11:00 or 15:00.',
        'window_preview' => 'Preview',
        'templates_heading' => 'Message templates',
        'templates_help' => 'Edit the copy for each update in English and Spanish. Leave a box empty to restore the default. Plain text becomes paragraphs automatically; HTML is allowed.',
        'template_en' => 'English',
        'template_es' => 'Español',
        'placeholders_heading' => 'Placeholders',
        'save' => 'Save settings',
        'saved' => 'Tracking notification settings saved.',
        'test_heading' => 'Send test notification',
        'test_help' => 'Sends a sample message to the admin email using the currently saved template, window and branding.',
        'test_event' => 'Update',
        'test_locale' => 'Language',
        'test_locale_en' => 'English',
        'test_locale_es' => 'Español',
        'test_recipient' => 'Send to',
        'test_submit' => 'Send test notification',
        'test_sent' => 'Test notification sent to :email.',
        'test_failed' => 'We could not send the test notification. Check the mail configuration and the email log.',
        'subscribers_heading' => 'Subscribers',
        'subscribers_help' => 'People who signed up for updates on a tracking number. Unsubscribe disables future sends; remove deletes the row.',
        'search_placeholder' => 'Tracking number, email or phone',
        'search' => 'Search',
        'clear' => 'Clear',
        'col_tracking' => 'Tracking number',
        'col_email' => 'Email',
        'col_phone' => 'Phone',
        'col_events' => 'Updates',
        'col_created' => 'Signed up',
        'col_active' => 'Status',
        'col_actions' => 'Actions',
        'active_yes' => 'Active',
        'active_no' => 'Unsubscribed',
        'unsubscribe' => 'Unsubscribe',
        'remove' => 'Remove',
        'no_subscribers' => 'No subscribers yet.',
        'subscribers_empty' => 'No subscribers match your search.',
        'confirm_remove' => 'Remove this subscriber permanently? This cannot be undone.',
        'confirm_unsubscribe' => 'Unsubscribe this subscriber? They will stop receiving updates.',
        'sub_removed' => 'Subscriber removed.',
        'sub_unsubscribed' => 'Subscriber unsubscribed.',
    ],
];
