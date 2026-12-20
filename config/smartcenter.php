<?php

return [

    'classification' => [
        // Abaixo desse valor, o atendimento vai para a triagem manual.
        'min_confidence' => (float) env('CLASSIFICATION_MIN_CONFIDENCE', 0.7),
    ],

];
