<?php

namespace App\Console\Commands\Okta;

use App\Models\Configuration\Okta\EdiWsToken;
use App\User;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UpdateUserAccessCommand extends Command
{
    protected $signature = 'system:user-access-by-okta';

    protected $description = 'Consulta los usuarios activos en OKTA para actualizar el ultimo inicio de sesion y la ultima actualizacion de contraseña.';

    private ?EdiWsToken $oktaConfig = null;

    private ?array $cachedToken = null;

    public function handle(): void
    {

        $users = User::where('statusid', 'E')
            ->whereNull('deleted_at')
            ->whereNotNull('auth0')
            ->select(['id', 'name', 'auth0', 'email', 'statusid', 'deleted_at'])->get();

        foreach ($users as $user) {

            $token = $this->obtener_token();
            $config = $this->getOktaConfig();

            DB::beginTransaction();
            try {

                $client = new Client([
                    'base_uri' => $config->baseuri,
                    'timeout' => $config->timeout ?? 30.0,
                ]);

                $response = $client->request('GET', 'api/v2/users/'.$user->auth0, [
                    'headers' => $this->buildAuthHeaders($token),
                ]);

                if ($response->getStatusCode() == 200) {
                    $data = json_decode((string) $response->getBody(), true);
                    Log::info($data);

                }

            } catch (Exception $e) {
                DB::rollBack();
                Log::error('Okta user creation failed: '.$e->getMessage());

                return;
            }
        }

    }

    private function buildAuthHeaders(array $token): array
    {
        return [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.$token['access_token'],
        ];
    }

    public function obtener_token(): array
    {
        if ($this->cachedToken !== null) {
            return $this->cachedToken;
        }

        $config = $this->getOktaConfig();

        try {
            $client = new Client([
                'base_uri' => $config->baseuri,
                'timeout' => $config->timeout ?? 30.0,
            ]);

            $response = $client->request('POST', '/oauth/token', [
                'json' => [
                    'client_id' => $config->client_id,
                    'client_secret' => $config->client_secret,
                    'audience' => $config->baseuri.'api/v2/',
                    'grant_type' => 'client_credentials',
                ],
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
            ]);

            $this->cachedToken = json_decode($response->getBody()->getContents(), true);

            return $this->cachedToken;
        } catch (ClientException $e) {
            Log::error('Okta token request failed: '.$e->getMessage());
            throw $e;
        }

    }

    private function getOktaConfig(): EdiWsToken
    {
        if ($this->oktaConfig === null) {
            $this->oktaConfig = EdiWsToken::where('servicetype', 'OKTA')->first();
        }

        return $this->oktaConfig;
    }
}
