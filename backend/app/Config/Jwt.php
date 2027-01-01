<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Jwt extends BaseConfig
{
    public string $secret;

    public string $issuer;

    public string $audience;

    public int $accessTTL;

    public int $refreshTTL;

    public function __construct()
    {
        parent::__construct();

        $this->secret = (string) env('JWT_SECRET', '');

        $this->issuer = (string) env(
            'JWT_ISSUER',
            'mediassist'
        );

        $this->audience = (string) env(
            'JWT_AUDIENCE',
            'mediassist-api'
        );

        $this->accessTTL = (int) env(
            'JWT_ACCESS_TTL',
            900
        );

        $this->refreshTTL = (int) env(
            'JWT_REFRESH_TTL',
            604800
        );
    }
}