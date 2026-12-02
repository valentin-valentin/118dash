<?php

return [

    // Tarif facturé à l'appelant, en euros la minute, facturé à la seconde sur la durée totale de l'appel (calls.total_duration).
    // Décision du propriétaire (02/12/2026) : « c'est 0,80 € la minute, facturé à la seconde ». Seul endroit où il est écrit :
    // colonne « Facturé » de la page Appels, sa ligne Total et l'export (CallController::billed).
    'client_rate_per_minute' => 0.80,

];
