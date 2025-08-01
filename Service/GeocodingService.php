<?php

namespace App\Service;

class GeocodingService
{
    public function __construct(
        private string $googleMapsApiKey = ''
    ) {
        // Service temporaire pour les migrations
    }

    public function getCoordinatesFromAddress(string $address): ?array
    {
        // TODO: Implémentation du service de géocodage
        return null;
    }
}