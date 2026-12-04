<?php

namespace Rt\OctopusAPI\Http;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Rt\OctopusAPI\Exception\OctopusApiException;

/**
 * Thin wrapper around Guzzle for the Octopus REST API.
 *
 * Authentication is HTTP basic auth with the API key as the username and an empty password.
 * List endpoints are paginated; getAllResults() follows the "next" links so callers receive every result.
 *
 * @see https://developer.octopus.energy/rest/guides/api-basics
 * @class RestClient
 * @package Rt\OctopusAPI\Http
 */
class RestClient
{
    public const BASE_URL = 'https://api.octopus.energy/v1/';

    /**
     * Safety net to stop a misbehaving "next" link from looping forever.
     */
    private const MAX_PAGES = 1000;

    /**
     * @param ClientInterface $httpClient
     * @param string|null $apiKey
     */
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly ?string $apiKey = null
    ) {
    }

    /**
     * @param string $pathOrUrl a path relative to BASE_URL (e.g. "accounts/A-123/") or an absolute URL
     * @param array $query
     * @param bool $authenticated whether to send the API key
     * @return array the decoded JSON body
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function get(string $pathOrUrl, array $query = [], bool $authenticated = false): array
    {
        $options = [
            'headers' => [
                'Accept' => 'application/json',
            ],
        ];
        if (!empty($query)) {
            $options['query'] = $query;
        }
        if ($authenticated) {
            if (empty($this->apiKey)) {
                throw new OctopusApiException('An API key is required for this request, but none has been set.');
            }
            $options['auth'] = [$this->apiKey, ''];
        }

        $response = $this->httpClient->request('GET', $this->buildUrl($pathOrUrl), $options);

        return self::decodeJson((string)$response->getBody());
    }

    /**
     * Fetch every page of a paginated list endpoint and return the merged "results".
     *
     * @param string $pathOrUrl
     * @param array $query
     * @param bool $authenticated
     * @return array
     * @throws GuzzleException
     * @throws OctopusApiException
     */
    public function getAllResults(string $pathOrUrl, array $query = [], bool $authenticated = false): array
    {
        $results = [];
        $page = $this->get($pathOrUrl, $query, $authenticated);
        $pages = 1;
        while (true) {
            if (!array_key_exists('results', $page) || !is_array($page['results'])) {
                throw new OctopusApiException('Unexpected response from the Octopus API: missing "results".');
            }
            array_push($results, ...$page['results']);

            $next = $page['next'] ?? null;
            if (empty($next)) {
                break;
            }
            if (++$pages > self::MAX_PAGES) {
                throw new OctopusApiException('Too many pages returned by the Octopus API.');
            }
            // The "next" URL already contains every query parameter, including the page number.
            $page = $this->get($next, [], $authenticated);
        }

        return $results;
    }

    /**
     * @param string $body
     * @return array
     * @throws OctopusApiException
     */
    public static function decodeJson(string $body): array
    {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new OctopusApiException('Unable to decode the response from the Octopus API: ' . json_last_error_msg());
        }

        return $decoded;
    }

    /**
     * @param string $pathOrUrl
     * @return string
     */
    private function buildUrl(string $pathOrUrl): string
    {
        if (preg_match('#^https?://#i', $pathOrUrl) === 1) {
            return $pathOrUrl;
        }

        return self::BASE_URL . ltrim($pathOrUrl, '/');
    }
}
