<?php

return [
    /*
     * Pages déjà refaites dans le nouveau style (nom du composant Inertia).
     * Elles seules suivent le thème clair / sombre ; les autres restent en clair tant qu'elles n'ont pas été refaites.
     * Lu par la vue racine (thème appliqué dès le chargement, sans flash) et partagé avec le front (navigations).
     */
    'redesigned' => [
        'Dashboard', 'Quality', 'Live', 'Service', 'BrandRequests', 'Brands',
        'Calls', 'CallDetails', 'CallReview', 'AgentAlerts', 'Blacklist', 'Phonenumbers', 'Sources', 'SourceDetail', 'SourceForm', 'Suppliers',
        'SuperviseurSettings', 'SipServer', 'Testers', 'Assistant', 'Centres', 'CentresReport', 'CallcenterPerformance',
        'TransferCheck', 'BrandSheet', 'SoftphoneHistory',
        'auth/Login', 'auth/ConfirmPassword',
    ],
];
