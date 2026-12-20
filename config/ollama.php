<?php

return [

    'url' => env('OLLAMA_URL', 'http://localhost:11434'),

    'model' => env('OLLAMA_MODEL', 'llama3.2:3b'),

    // A primeira chamada carrega o modelo na memória e pode demorar.
    'timeout' => (int) env('OLLAMA_TIMEOUT', 120),

];
