<?php

return [
    // Разрешаем регистрацию OAuth-клиентов только с обратным адресом ChatGPT.
    'redirect_domains' => ['https://chatgpt.com', 'https://chat.openai.com'],
    'allowed_custom_schemes' => [],
    'authorization_server' => null,
];
