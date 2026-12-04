<?php

namespace Rt\OctopusAPI;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Rt\OctopusAPI\Dto\TelemetryDto;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\Http\RestClient;

/**
 * Minimal client for the Octopus Energy (Kraken) GraphQL API.
 *
 * Authentication uses the obtainKrakenToken mutation, either with an email and password or with an API key.
 * Tokens are valid for 60 minutes; a new one is obtained automatically shortly before the current one expires.
 *
 * @see https://developer.octopus.energy/graphql/guides
 * @class OctopusGraphQL
 * @package Rt\OctopusAPI
 */
class OctopusGraphQL
{
    public const URL = 'https://api.octopus.energy/v1/graphql/';

    /**
     * Obtain a new token this many seconds before the current one expires.
     */
    private const TOKEN_EXPIRY_MARGIN = 60;

    /**
     * @var string|null
     */
    protected string|null $email;

    /**
     * @var string|null
     */
    protected string|null $password;

    /**
     * @var string|null
     */
    protected string|null $apiKey;

    /**
     * @var string|null
     */
    protected string|null $token = null;

    /**
     * @var int|null unix timestamp the token expires at, if known
     */
    protected int|null $tokenExpiresAt = null;

    /**
     * @var string
     */
    protected string $accountNumber;

    /**
     * @var string|null
     */
    protected string|null $meterDeviceId = null;

    /**
     * @var ClientInterface
     */
    protected ClientInterface $httpClient;

    /**
     * OctopusGraphQL constructor.
     *
     * Either an email and password, an API key, or an existing token must be provided. No request is made
     * until a method that needs a token is called.
     *
     * @param string|null $email
     * @param string|null $password
     * @param string $accountNumber
     * @param string|null $token (optional) an existing Kraken token
     * @param ClientInterface|null $httpClient (optional)
     * @param string|null $apiKey (optional) used to authenticate if no email/password is provided
     */
    public function __construct(
        ?string $email,
        ?string $password,
        string $accountNumber,
        ?string $token = null,
        ?ClientInterface $httpClient = null,
        ?string $apiKey = null
    ) {
        $this->email = $email;
        $this->password = $password;
        $this->accountNumber = $accountNumber;
        $this->apiKey = $apiKey;
        if (!empty($token)) {
            $this->token = $token;
        }
        $this->httpClient = $httpClient ?? new Client();
    }

    /**
     * @return string
     */
    protected function getAccountNumber(): string
    {
        return $this->accountNumber;
    }

    /**
     * Get a Kraken token, obtaining a new one if there isn't one or it's about to expire.
     *
     * @return string
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getToken(): string
    {
        if ($this->token !== null
            && ($this->tokenExpiresAt === null || $this->tokenExpiresAt - self::TOKEN_EXPIRY_MARGIN > time())) {
            return $this->token;
        }

        if (!empty($this->email) && !empty($this->password)) {
            $data = $this->query(
                'mutation krakenTokenAuthentication($email: String!, $password: String!) {obtainKrakenToken(input: {email: $email, password: $password}) {token payload}}',
                ['email' => $this->email, 'password' => $this->password],
                false
            );
        } elseif (!empty($this->apiKey)) {
            $data = $this->query(
                'mutation krakenTokenAuthentication($apiKey: String!) {obtainKrakenToken(input: {APIKey: $apiKey}) {token payload}}',
                ['apiKey' => $this->apiKey],
                false
            );
        } else {
            throw new OctopusApiException(
                'Unable to obtain a token: set an email and password, or an API key.'
            );
        }

        $token = $data['obtainKrakenToken']['token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new OctopusApiException('The Octopus API did not return a token.');
        }
        $this->token = $token;
        $exp = $data['obtainKrakenToken']['payload']['exp'] ?? null;
        $this->tokenExpiresAt = is_numeric($exp) ? (int)$exp : null;

        return $this->token;
    }

    /**
     * Get the live consumption (demand, in watts) of the meter, usually where an Octopus Home Mini is installed.
     * The value can be negative when exporting (e.g. solar).
     *
     * @param string|null $meterDeviceId (optional)
     * @return int
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getLiveConsumption(string|null $meterDeviceId = null): int
    {
        $demand = $this->getLiveTelemetry($meterDeviceId)->getDemand();
        if ($demand === null) {
            throw new OctopusApiException('The latest telemetry reading did not include a demand value.');
        }

        return $demand;
    }

    /**
     * Get the latest telemetry reading for the meter.
     *
     * @param string|null $meterDeviceId (optional)
     * @return TelemetryDto
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getLiveTelemetry(string|null $meterDeviceId = null): TelemetryDto
    {
        if ($meterDeviceId === null) {
            $meterDeviceId = $this->getMeterDeviceId();
        }

        $data = $this->query(
            'query getSmartMeterTelemetry($meterDeviceId: String!) {smartMeterTelemetry(deviceId: $meterDeviceId) {readAt demand consumption consumptionDelta export}}',
            ['meterDeviceId' => $meterDeviceId]
        );

        $readings = $data['smartMeterTelemetry'] ?? null;
        if (!is_array($readings) || empty($readings)) {
            throw new OctopusApiException('No telemetry was returned for device ' . $meterDeviceId);
        }

        // With no start/end the API returns the most recent reading.
        $latest = end($readings);
        try {
            return TelemetryDto::inflate($latest);
        } catch (Exception $e) {
            throw new OctopusApiException('Unable to parse telemetry: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Get the device ID of the smart meter / Home Mini for the account.
     *
     * @return string
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getMeterDeviceId(): string
    {
        if ($this->meterDeviceId !== null) {
            return $this->meterDeviceId;
        }

        // Documented approach: the account's active electricity agreements -> meters -> smart devices.
        $data = $this->query(
            'query getAccountDevices($accountNumber: String!) {account(accountNumber: $accountNumber) {electricityAgreements(active: true) {meterPoint {meters(includeInactive: false) {smartDevices {deviceId}}}}}}',
            ['accountNumber' => $this->getAccountNumber()]
        );

        foreach ($data['account']['electricityAgreements'] ?? [] as $agreement) {
            foreach ($agreement['meterPoint']['meters'] ?? [] as $meter) {
                foreach ($meter['smartDevices'] ?? [] as $device) {
                    if (!empty($device['deviceId'])) {
                        return $this->meterDeviceId = $device['deviceId'];
                    }
                }
            }
        }

        throw new OctopusApiException('No smart meter device was found for account ' . $this->getAccountNumber());
    }

    /**
     * Run a GraphQL query and return its "data".
     *
     * @param string $query
     * @param array $variables
     * @param bool $authenticated
     * @return array
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function query(string $query, array $variables = [], bool $authenticated = true): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];
        if ($authenticated) {
            $headers['Authorization'] = $this->getToken();
        }

        $response = $this->httpClient->request('POST', self::URL, [
            'headers' => $headers,
            'body' => json_encode([
                'query' => $query,
                // An empty PHP array encodes as [], which the API rejects; it must be an object.
                'variables' => (object)$variables,
            ], JSON_THROW_ON_ERROR),
        ]);

        $decoded = RestClient::decodeJson((string)$response->getBody());
        if (!empty($decoded['errors'])) {
            $messages = [];
            foreach ($decoded['errors'] as $error) {
                $message = $error['message'] ?? 'Unknown error';
                if (!empty($error['extensions']['errorDescription'])) {
                    $message .= ' ' . $error['extensions']['errorDescription'];
                }
                if (!empty($error['extensions']['errorCode'])) {
                    $message .= ' (' . $error['extensions']['errorCode'] . ')';
                }
                $messages[] = $message;
            }
            throw new OctopusApiException('Octopus GraphQL error: ' . implode('; ', $messages));
        }
        if (!isset($decoded['data']) || !is_array($decoded['data'])) {
            throw new OctopusApiException('Unexpected GraphQL response from the Octopus API: missing "data".');
        }

        return $decoded['data'];
    }
}
