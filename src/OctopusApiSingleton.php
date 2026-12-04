<?php

namespace Rt\OctopusAPI;

use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Rt\OctopusAPI\Dto\AccountDto;
use Rt\OctopusAPI\Exception\OctopusApiException;
use Rt\OctopusAPI\Http\RestClient;
use Rt\OctopusAPI\Services\ElectricityService;

/**
 * @class OctopusApiSingleton
 * @package Rt\OctopusAPI
 */
class OctopusApiSingleton
{
    /**
     * @var OctopusApiSingleton|null
     */
    protected static OctopusApiSingleton|null $instance = null;

    /**
     * @var string|null
     */
    protected string|null $email = null;

    /**
     * @var string|null
     */
    protected string|null $mpan = null;

    /**
     * @var string|null
     */
    protected string|null $serialNumber = null;

    /**
     * @var string|null
     */
    protected string|null $apiKey = null;

    /**
     * @var string|null
     */
    protected string|null $password = null;

    /**
     * @var string|null
     */
    protected string|null $accountNumber = null;

    /**
     * @var OctopusGraphQL|null
     */
    protected OctopusGraphQL|null $graphql = null;

    /**
     * @var ElectricityService|null
     */
    private ElectricityService|null $electricityService = null;

    /**
     * @var ClientInterface|null
     */
    private ClientInterface|null $httpClient = null;

    /**
     * @var RestClient|null
     */
    private RestClient|null $restClient = null;

    /**
     * OctopusApiSingleton constructor. Protected to prevent instantiation
     */
    protected function __construct()
    {
    }

    /**
     * @return OctopusApiSingleton
     */
    public static function getInstance(): OctopusApiSingleton
    {
        if (null === static::$instance) {
            static::$instance = new static();
        }
        return static::$instance;
    }

    /**
     * Discard the shared instance (and everything it has cached, such as tokens). Mainly useful in tests.
     *
     * @return void
     */
    public static function resetInstance(): void
    {
        static::$instance = null;
    }

    /**
     * @param string $email
     * @return OctopusApiSingleton
     */
    public function setEmail(string $email): OctopusApiSingleton
    {
        $this->email = $email;
        $this->graphql = null;
        return $this;
    }

    /**
     * @param string $password
     * @return OctopusApiSingleton
     */
    public function setPassword(string $password): OctopusApiSingleton
    {
        $this->password = $password;
        $this->graphql = null;
        return $this;
    }

    /**
     * @param string $accountNumber
     * @return OctopusApiSingleton
     */
    public function setAccountNumber(string $accountNumber): OctopusApiSingleton
    {
        $this->accountNumber = $accountNumber;
        $this->graphql = null;
        return $this;
    }

    /**
     * @param string $mpan
     * @return OctopusApiSingleton
     */
    public function setMpan(string $mpan): OctopusApiSingleton
    {
        $this->mpan = $mpan;
        return $this;
    }

    /**
     * @param string $serialNumber
     * @return OctopusApiSingleton
     */
    public function setSerialNumber(string $serialNumber): OctopusApiSingleton
    {
        $this->serialNumber = $serialNumber;
        return $this;
    }

    /**
     * @param string $apiKey
     * @return OctopusApiSingleton
     */
    public function setApiKey(string $apiKey): OctopusApiSingleton
    {
        $this->apiKey = $apiKey;
        $this->graphql = null;
        $this->restClient = null;
        return $this;
    }

    /**
     * Use a custom Guzzle client (for example one with a proxy, timeouts, or a mock handler for tests).
     *
     * @param ClientInterface $httpClient
     * @return OctopusApiSingleton
     */
    public function setHttpClient(ClientInterface $httpClient): OctopusApiSingleton
    {
        $this->httpClient = $httpClient;
        $this->graphql = null;
        $this->restClient = null;
        return $this;
    }

    /**
     * @return ClientInterface
     */
    public function getHttpClient(): ClientInterface
    {
        if (null === $this->httpClient) {
            $this->httpClient = new Client(['timeout' => 30]);
        }
        return $this->httpClient;
    }

    /**
     * @return RestClient
     */
    public function getRestClient(): RestClient
    {
        if (null === $this->restClient) {
            $this->restClient = new RestClient($this->getHttpClient(), $this->apiKey);
        }
        return $this->restClient;
    }

    /**
     * @return string
     * @throws OctopusApiException if not set
     */
    public function getEmail(): string
    {
        return $this->requireValue($this->email, 'email');
    }

    /**
     * @return string
     * @throws OctopusApiException if not set
     */
    public function getPassword(): string
    {
        return $this->requireValue($this->password, 'password');
    }

    /**
     * @return string
     * @throws OctopusApiException if not set
     */
    public function getAccountNumber(): string
    {
        return $this->requireValue($this->accountNumber, 'account number');
    }

    /**
     * @return string
     * @throws OctopusApiException if not set
     */
    public function getMpan(): string
    {
        return $this->requireValue($this->mpan, 'MPAN');
    }

    /**
     * @return string
     * @throws OctopusApiException if not set
     */
    public function getSerialNumber(): string
    {
        return $this->requireValue($this->serialNumber, 'meter serial number');
    }

    /**
     * @return string
     * @throws OctopusApiException if not set
     */
    public function getApiKey(): string
    {
        return $this->requireValue($this->apiKey, 'API key');
    }

    /**
     * Get the GraphQL client. Authenticates with the email and password if both are set, otherwise with the API key.
     *
     * @return OctopusGraphQL
     * @throws OctopusApiException
     */
    public function getOctopusGraphQL(): OctopusGraphQL
    {
        if (null !== $this->graphql) {
            return $this->graphql;
        }
        if ((empty($this->email) || empty($this->password)) && empty($this->apiKey)) {
            throw new OctopusApiException(
                'The GraphQL API requires either an email and password, or an API key, to be set.'
            );
        }

        $this->graphql = new OctopusGraphQL(
            $this->email,
            $this->password,
            $this->getAccountNumber(),
            null,
            $this->getHttpClient(),
            $this->apiKey
        );

        return $this->graphql;
    }

    /**
     * @return ElectricityService
     */
    public function getElectricityService(): ElectricityService
    {
        if (null === $this->electricityService) {
            $this->electricityService = new ElectricityService($this);
        }

        return $this->electricityService;
    }

    /**
     * Retrieve the account, including its properties, meter points, meters and agreements (tariffs).
     * Requires the account number and API key.
     *
     * @return AccountDto
     * @throws GuzzleException
     * @throws OctopusApiException
     * @throws Exception
     */
    public function getAccount(): AccountDto
    {
        $this->getApiKey();
        $decoded = $this->getRestClient()->get(
            'accounts/' . rawurlencode($this->getAccountNumber()) . '/',
            [],
            true
        );

        return AccountDto::inflate($decoded);
    }

    /**
     * @param string|null $value
     * @param string $name
     * @return string
     * @throws OctopusApiException
     */
    private function requireValue(?string $value, string $name): string
    {
        if ($value === null || $value === '') {
            throw new OctopusApiException(sprintf('The %s has not been set.', $name));
        }
        return $value;
    }
}
