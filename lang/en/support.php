<?php

/*
| Support chat + contact form copy (English).
| Used by resources/views/public/support.blade.php, the support-chat.js widget,
| the support lookup contact form and the support chat email.
*/

return [
    'chat' => [
        'heading' => 'Chat with support',
        'badge' => 'Live chat',
        'promise' => "You're chatting with FedEx support — we usually reply within :hours hours.",
        'promise_short' => 'We usually reply within :hours hours.',
        'empty' => 'Start the conversation below. Tell us what happened and include a tracking number if you have one.',
        'name' => 'Your name',
        'email' => 'Email address',
        'identity_hint' => 'So we can reply to you, tell us your name and email.',
        'placeholder' => 'Type your message…',
        'send' => 'Send',
        'sending' => 'Sending…',
        'you' => 'You',
        'support_agent' => 'FedEx Support',
        'system' => 'Support',
        'closed' => 'This conversation is closed. Send a new message to reopen it.',
        'note' => 'Replies appear here and by email. Need to attach photos or documents? Send a support ticket too.',
        'error' => 'Something went wrong while sending. Please try again, or use the contact form below.',
        'error_identity' => 'Please add your name and email so we can reply.',
        'loading' => 'Loading your conversation…',
        'no_js' => 'Chat needs JavaScript. Please use the contact form or email us.',
        'assistant_fallback' => 'Chat with our support team on the <a href="/portal/support#support-chat">Support page</a>.',
        'open' => 'Chat with support',
        'back_to_assistant' => 'Back to assistant',
    ],
    'contact' => [
        'heading' => 'Contact support',
        'send_message' => 'Send us a message',
        'intro' => 'Send us the details and we will open a support ticket for you. We usually reply within :hours hours.',
        'subject_ticket' => 'Support request about ticket :ref',
        'subject_tracking' => 'Help with tracking :tracking',
        'subject_default' => 'Support request: :query',
        'name' => 'Your name',
        'email' => 'Email address',
        'subject' => 'Subject',
        'tracking' => 'Tracking number (optional)',
        'message' => 'What can we help with?',
        'message_placeholder' => 'Tell us what happened…',
        'submit' => 'Send to support',
        'submitting' => 'Sending…',
        'success_title' => 'Message sent — thank you!',
        'success' => 'Your support request :reference was received. We will reply to :email within :hours hours.',
        'reference' => 'Reference: :reference',
        'error' => 'We could not send your message. Please check the fields and try again.',
        'from_lookup' => 'We could not find a match for :query. Send us a message below and we will help.',
    ],
];
