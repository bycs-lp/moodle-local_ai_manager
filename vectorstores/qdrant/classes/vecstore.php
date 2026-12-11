<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace aivecstore_qdrant;

use core\http_client;
use local_ai_manager\base_vecstore;
use local_ai_manager\collection_not_found_exception;
use local_ai_manager\local\vecstore_query_response;
use local_ai_manager\local\vecstore_response;
use local_ai_manager\local\vector_record;

/**
 * Vector store implementation for the Qdrant vector database.
 *
 * Talks to a Qdrant server over its REST API using the connection details (endpoint, API key) of the configured
 * {@see base_vecstore_instance}. Collections use the cosine metric.
 *
 * @package    aivecstore_qdrant
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class vecstore extends base_vecstore {
    #[\Override]
    public function is_available(): vecstore_response {
        // Listing collections requires the server to be reachable and the API key (if any) to be valid.
        $response = $this->request('GET', '/collections');
        if ($response['status'] === 200) {
            return vecstore_response::create_from_result();
        }
        if ($response['status'] === 401 || $response['status'] === 403) {
            return $this->create_error_response($response, get_string('error_authenticationfailed', 'aivecstore_qdrant'));
        }
        return $this->create_error_response($response, get_string('vecstoreerror_connect', 'local_ai_manager'));
    }

    #[\Override]
    public function create_collection(string $collection, int $dimensions): vecstore_response {
        $body = [
            'vectors' => [
                'size' => $dimensions,
                'distance' => 'Cosine',
            ],
        ];
        $response = $this->request('PUT', '/collections/' . rawurlencode($collection), $body);
        if ($response['status'] !== 200) {
            return $this->create_error_response($response, get_string('vecstoreerror_createcollection', 'local_ai_manager'));
        }
        // Retrieval and deletion always filter by document id, without a payload index Qdrant filters inefficiently.
        $indexbody = ['field_name' => vector_record::PAYLOAD_DOCUMENTID, 'field_schema' => 'integer'];
        $response = $this->request('PUT', '/collections/' . rawurlencode($collection) . '/index?wait=true', $indexbody);
        if ($response['status'] !== 200) {
            return $this->create_error_response($response, get_string('vecstoreerror_createindex', 'local_ai_manager'));
        }
        return vecstore_response::create_from_result();
    }

    #[\Override]
    public function delete_collection(string $collection): vecstore_response {
        $response = $this->request('DELETE', '/collections/' . rawurlencode($collection));
        if ($response['status'] === 200) {
            return vecstore_response::create_from_result();
        }
        return $this->create_error_response($response, get_string('vecstoreerror_deletecollection', 'local_ai_manager'));
    }

    #[\Override]
    protected function replace_embeddings(string $collection, array $documentids, array $embeddings): vecstore_response {
        // Qdrant has no transactions: the new points are stored first and the old points are deleted afterwards, so the
        // old points are kept if storing fails.
        $points = [];
        foreach ($embeddings as $embedding) {
            $vector = json_decode($embedding->get_vector(), true, flags: JSON_THROW_ON_ERROR);
            $points[] = [
                // Qdrant requires a point id; we generate a UUID as callers do not manage record references.
                'id' => \core\uuid::generate(),
                'vector' => array_values($vector),
                'payload' => $embedding->to_payload(),
            ];
        }
        $path = '/collections/' . rawurlencode($collection) . '/points?wait=true';
        $response = $this->request('PUT', $path, ['points' => $points]);
        if ($response['status'] === 404) {
            throw new collection_not_found_exception();
        }
        if ($response['status'] !== 200) {
            return $this->create_error_response($response, get_string('vecstoreerror_storeembeddings', 'local_ai_manager'));
        }

        // If deleting the old points fails, the documents keep old and new points until the next indexing replaces them.
        $path = '/collections/' . rawurlencode($collection) . '/points/delete?wait=true';
        $body = [
            'filter' => [
                'must' => [
                    ['key' => vector_record::PAYLOAD_DOCUMENTID, 'match' => ['any' => $documentids]],
                ],
                'must_not' => [
                    ['has_id' => array_column($points, 'id')],
                ],
            ],
        ];
        $response = $this->request('POST', $path, $body);
        if ($response['status'] !== 200) {
            return $this->create_error_response($response, get_string('vecstoreerror_deleteembeddings', 'local_ai_manager'));
        }
        return vecstore_response::create_from_result();
    }

    #[\Override]
    public function query_collection(string $collection, array $vector, int $topk = 5, array $filters = []): vecstore_response {
        $body = [
            'vector' => array_values($vector),
            'limit' => $topk,
            'with_payload' => true,
            // The vectors are not needed by callers, reading them would multiply the transferred data.
            'with_vector' => false,
        ];
        if (!empty($filters)) {
            $body['filter'] = $this->build_filter($filters);
        }
        $response = $this->request('POST', '/collections/' . rawurlencode($collection) . '/points/search', $body);
        // A missing collection contains no vectors.
        if ($response['status'] === 404 || ($response['status'] === 200 && empty($response['data']['result']))) {
            return vecstore_response::create_from_query_result(vecstore_query_response::create_from_empty_result());
        }
        if ($response['status'] !== 200) {
            return $this->create_error_response($response, get_string('vecstoreerror_query', 'local_ai_manager'));
        }
        $matches = [];
        // The collections use the cosine metric, so the score is the cosine similarity.
        foreach ($response['data']['result'] as $hit) {
            $matches[] = vector_record::from_payload(
                '',
                $hit['payload'] ?? [],
                (float) $hit['score']
            );
        }
        return vecstore_response::create_from_query_result(vecstore_query_response::create_from_result($matches));
    }

    #[\Override]
    protected function get_document_from_collection(string $collection, int $documentid, array $filters): vecstore_response {
        $records = [];
        $offset = null;
        do {
            // The vectors are not needed, reading them would multiply the transferred data.
            $body = [
                'limit' => 100,
                'with_payload' => true,
                'with_vector' => false,
                'filter' => $this->build_filter([vector_record::PAYLOAD_DOCUMENTID => $documentid] + $filters),
            ];
            if (!is_null($offset)) {
                $body['offset'] = $offset;
            }
            $response = $this->request('POST', '/collections/' . rawurlencode($collection) . '/points/scroll', $body);
            // A missing collection contains no vectors.
            if ($response['status'] === 404) {
                return vecstore_response::create_from_query_result(vecstore_query_response::create_from_empty_result());
            }
            if ($response['status'] !== 200) {
                return $this->create_error_response($response, get_string('vecstoreerror_fetchdocument', 'local_ai_manager'));
            }
            foreach ($response['data']['result']['points'] ?? [] as $point) {
                $records[] = vector_record::from_payload('', $point['payload'] ?? []);
            }
            $offset = $response['data']['result']['next_page_offset'] ?? null;
        } while (!is_null($offset));
        return vecstore_response::create_from_query_result(vecstore_query_response::create_from_result($records));
    }

    #[\Override]
    protected function delete_from_collection(string $collection, int ...$documentids): vecstore_response {
        if (empty($documentids)) {
            return vecstore_response::create_from_result();
        }
        $path = '/collections/' . rawurlencode($collection) . '/points/delete?wait=true';
        $body = [
            'filter' => [
                'must' => [
                    ['key' => vector_record::PAYLOAD_DOCUMENTID, 'match' => ['any' => array_values($documentids)]],
                ],
            ],
        ];
        $response = $this->request('POST', $path, $body);
        // A missing collection contains no embeddings, so there is nothing left to delete.
        if ($response['status'] === 200 || $response['status'] === 404) {
            return vecstore_response::create_from_result();
        }
        return $this->create_error_response($response, get_string('vecstoreerror_deleteembeddings', 'local_ai_manager'));
    }

    /**
     * Builds the Qdrant filter of payload filters, see {@see base_vecstore::query()}.
     *
     * @param array $filters the payload filters
     * @return array the Qdrant filter
     */
    protected function build_filter(array $filters): array {
        $must = [];
        foreach ($filters as $key => $value) {
            // An array value matches any of the given values (IN semantics); a scalar matches exactly.
            $must[] = is_array($value)
                ? ['key' => $key, 'match' => ['any' => array_values($value)]]
                : ['key' => $key, 'match' => ['value' => $value]];
        }
        return ['must' => $must];
    }

    /**
     * Creates a standardized error response from a qdrant request payload.
     *
     * The error of qdrant is technical and may reveal internals of the server, so it is only part of the debug info.
     *
     * @param array $response the response array from {@see self::request()}
     * @param string $errormessage the localized error message shown to the user
     * @return vecstore_response the standardized error response
     */
    protected function create_error_response(array $response, string $errormessage): vecstore_response {
        // The keys blocked and error are only set if no request has been sent or no response has been received.
        if (!empty($response['blocked'])) {
            return vecstore_response::create_from_error(400, get_string('error_endpointblocked', 'aivecstore_qdrant'), '');
        }
        if ($response['status'] === 0) {
            // Status 0 means that the qdrant endpoint could not be reached at all.
            return vecstore_response::create_from_error(500, $errormessage, $response['error'] ?? '');
        }
        return vecstore_response::create_from_error(
            $response['status'],
            $errormessage,
            json_encode($response['data'], JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Performs a request against the configured Qdrant endpoint.
     *
     * @param string $method the HTTP method (GET, PUT, POST, DELETE)
     * @param string $path the path (including leading slash and any query string) appended to the endpoint
     * @param ?array $body optional payload that will be JSON-encoded into the request body
     * @return array ['status' => int HTTP status (0 on connection failure), 'data' => mixed decoded JSON body or null], on
     *  connection failure additionally 'blocked' => true if the URL is blocked by the cURL security settings, otherwise
     *  'error' => string technical error message
     */
    protected function request(string $method, string $path, ?array $body = null): array {
        $endpoint = rtrim((string) $this->instance->get_endpoint(), '/');
        if (empty($endpoint)) {
            return ['status' => 0, 'data' => null, 'error' => 'No endpoint configured.'];
        }
        // The http client checks the cURL security settings as well, but its exception does not tell the reason apart from
        // other connection failures.
        if ((new \core\files\curl_security_helper())->url_is_blocked($endpoint . $path)) {
            return ['status' => 0, 'data' => null, 'blocked' => true];
        }

        $client = new http_client([
            'timeout' => (int) (get_config('local_ai_manager', 'requesttimeout') ?: 30),
            'verify' => !empty(get_config('local_ai_manager', 'verifyssl')),
            'http_errors' => false,
        ]);

        $options = ['headers' => $this->get_headers()];
        if (!is_null($body)) {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = json_encode($body);
        }

        try {
            $response = $client->request($method, $endpoint . $path, $options);
        } catch (\Throwable $e) {
            return ['status' => 0, 'data' => null, 'error' => $e->getMessage()];
        }

        return [
            'status' => $response->getStatusCode(),
            'data' => json_decode($response->getBody()->getContents(), true),
        ];
    }

    /**
     * Builds the request headers, including the Qdrant API key when one is configured.
     *
     * @return array the headers
     */
    protected function get_headers(): array {
        $headers = [];
        $apikey = $this->instance->get_secret();
        if (!empty($apikey)) {
            $headers['api-key'] = $apikey;
        }
        return $headers;
    }
}
