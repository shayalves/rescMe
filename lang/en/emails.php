<?php

return [
    'recovery' => [
        'subject' => 'Recover your RescMe account',
        'intro' => 'Use the code below to recover your account:',
        'expiration' => 'The code expires in :minutes minutes and can be used only once.',
        'requested' => 'This message was sent at the request of the account holder.',
        'not_requested' => 'If you did not request this recovery, ignore this email.',
    ],
    'contact_message' => [
        'subject' => 'Emergency message from :sender',
        'greeting' => 'Hello, :contact!',
        'danger' => ':sender may be in danger and sent you a message through RescMe.',
        'message_label' => 'Message content:',
        'location_label' => 'Last known location:',
        'location_time' => 'at :date',
    ],
    'contact_form' => [
        'subject' => '[Contact] :subject',
        'heading' => 'New message received',
        'name' => 'Name',
        'email' => 'Email',
        'subject_label' => 'Subject',
        'message' => 'Message',
    ],
    'layout' => [
        'footer' => 'RescMe helps you stay connected with the people you trust.',
        'website' => 'Visit the RescMe website',
    ],
];
