<?php

declare(strict_types=1);

namespace Tahsilat\Service;

use Tahsilat\Exception\ApiErrorException;
use Tahsilat\Exception\AuthenticationException;
use Tahsilat\Exception\InvalidRequestException;
use Tahsilat\Resource\Customer;
use Tahsilat\Resource\CustomerSearchResult;

/**
 * Service for customer operations
 *
 * @package Tahsilat\Service
 */
class CustomerService extends AbstractService
{
    /**
     * Create a new customer
     *
     * @param array<string, mixed> $params Customer parameters
     * @param array<string, mixed> $opts Request options
     * @return Customer Customer resource
     * @throws AuthenticationException
     */
    public function create(array $params = [], array $opts = []): Customer
    {
        $response = $this->request('post', '/customers', $this->formatMetadata($params), $opts);

        return new Customer($response);
    }

    /**
     * Retrieve a customer by ID
     *
     * @param int|string $customerId Customer ID
     * @param array<string, mixed> $opts Request options
     * @return Customer Customer resource
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function retrieve($customerId, array $opts = []): Customer
    {
        $response = $this->request('get', '/customers/' . $this->pathId($customerId, 'Customer'), [], $opts);

        return new Customer($response);
    }

    /**
     * Update a customer
     *
     * The API expects the full set of fields, not a partial patch: `name`, `lastname`,
     * `email`, `phone` and `country` are required.
     *
     * @param int|string $customerId Customer ID
     * @param array<string, mixed> $params Customer parameters
     * @param array<string, mixed> $opts Request options
     * @return Customer Customer resource
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function update($customerId, array $params, array $opts = []): Customer
    {
        $response = $this->request('post', '/customers/' . $this->pathId($customerId, 'Customer'), $this->formatMetadata($params), $opts);

        return new Customer($response);
    }

    /**
     * Search customers
     *
     * @param array<string, mixed> $params Filters and pagination; leave empty for the first page
     * @param array<string, mixed> $opts Request options
     * @return CustomerSearchResult One page of customers
     * @throws AuthenticationException
     * @throws ApiErrorException
     */
    public function search(array $params = [], array $opts = []): CustomerSearchResult
    {
        $response = $this->request('get', '/customers/search', $params, $opts);

        $customers = [];

        foreach ($response['customers'] ?? [] as $row) {
            $customers[] = new Customer($row);
        }

        return new CustomerSearchResult(['meta' => $response['meta'] ?? [], 'customers' => $customers]);
    }

    /**
     * Delete a customer
     *
     * @param int|string $customerId Customer ID
     * @param array<string, mixed> $opts Request options
     * @return bool Always true; a refused deletion throws
     * @throws AuthenticationException
     * @throws ApiErrorException
     * @throws InvalidRequestException
     */
    public function delete($customerId, array $opts = []): bool
    {
        $this->request('delete', '/customers/' . $this->pathId($customerId, 'Customer'), [], $opts);

        return true;
    }
}
