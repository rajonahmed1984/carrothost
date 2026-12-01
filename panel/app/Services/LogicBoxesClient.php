<?php

namespace App\Services;

use App\Models\Registrar;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * LogicBoxes HTTP API access, used by StarGate/UK2 and ResellCube.
 * Lookups are GET; changes are POST. Register, transfer and renew spend the reseller
 * balance (invoice-option=NoInvoice charges it at once), so callers confirm first.
 */
class LogicBoxesClient
{
    public function __construct(private Registrar $registrar) {}

    public function balance(): array
    {
        return $this->get('billing/reseller-balance.json', ['reseller-id' => $this->registrar->reseller_id]);
    }

    /** $tld without the leading dot, e.g. com or com.bd. */
    public function isAvailable(string $sld, string $tld): bool
    {
        $result = $this->get('domains/available.json', ['domain-name' => $sld, 'tlds' => $tld]);
        // Keyed by the full domain name, e.g. {"example.com": {"status": "available"}}.
        $status = ($result["{$sld}.{$tld}"] ?? reset($result) ?: [])['status'] ?? null;

        if (! is_string($status)) {
            throw new RuntimeException('Registrar returned no availability status.');
        }

        return $status === 'available';
    }

    public function isPremium(string $domain): bool
    {
        $premium = $this->get('domains/premium-check.json', ['domain-name' => $domain])['premium'] ?? false;

        return $premium === true || $premium === 'true';
    }

    /**
     * One page of the reseller account's own transactions ("My Transactions"), newest first.
     * Falls back to sub-reseller transactions if my-transactions returns empty.
     * Rows come keyed "1", "2"...; "recsindb" is the total.
     */
    public function transactions(int $page, int $perPage = 250, ?int $sinceEpoch = null): array
    {
        $params = array_filter([
            'no-of-records' => $perPage,
            'page-no' => $page,
            'transaction-date-start' => $sinceEpoch,
        ], fn ($v) => $v !== null);

        $result = $this->get('billing/my-transactions/search.json', $params);
        $hasRows = (int) ($result['recsindb'] ?? 0) > 0
            || collect($result)->contains(fn ($v, $k) => is_numeric($k) && is_array($v));

        if (! $hasRows) {
            try {
                $fallback = $this->get('billing/reseller-transactions/search.json', $params);
                if ((int) ($fallback['recsindb'] ?? 0) > 0 || collect($fallback)->contains(fn ($v, $k) => is_numeric($k) && is_array($v))) {
                    return $fallback;
                }
            } catch (Throwable) {
                // Keep the primary empty result if the fallback endpoint is not applicable.
            }
        }

        return $result;
    }

    /* ---------- Products ---------- */

    /** Product keys by category; "domorder" maps each domain product key to its TLDs. */
    public function categoryKeys(): array
    {
        return $this->get('products/category-keys-mapping.json', []);
    }

    /** The selling prices set for sub-resellers, keyed by product key, then action, then years. A fallback for cost prices. */
    public function resellerPrices(): array
    {
        return $this->get('products/reseller-price.json', ['reseller-id' => $this->registrar->reseller_id]);
    }

    /** What each product costs this account at its parent (the registrar), keyed by product key, then action, then years. */
    public function resellerCostPrices(): array
    {
        return $this->get('products/reseller-cost-price.json', []);
    }

    /* ---------- Domains: lookups ---------- */

    /** The order id of a domain in this reseller account, or null when it is not there. */
    public function orderId(string $domain): ?string
    {
        try {
            $id = $this->request('get', 'domains/orderid.json', ['domain-name' => $domain]);
        } catch (RuntimeException $e) {
            if (preg_match("/not (be )?found|no entity|invalid domain|does ?n[o']t exist/i", $e->getMessage())) {
                return null;
            }

            throw $e;
        }

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }

    /** Everything about one order: status, expiry, nameservers, lock, privacy, contacts and EPP code. */
    public function details(string $orderId): array
    {
        return $this->get('domains/details.json', ['order-id' => $orderId, 'options' => 'All']);
    }

    /* ---------- Domains: changes (free) ---------- */

    /** @param list<string> $nameservers */
    public function modifyNameservers(string $orderId, array $nameservers): array
    {
        return $this->post('domains/modify-ns.json', ['order-id' => $orderId, 'ns' => array_values($nameservers)]);
    }

    public function setTheftProtection(string $orderId, bool $on): array
    {
        return $this->post($on ? 'domains/enable-theft-protection.json' : 'domains/disable-theft-protection.json', ['order-id' => $orderId]);
    }

    public function setPrivacy(string $orderId, bool $on): array
    {
        return $this->post('domains/modify-privacy-protection.json', [
            'order-id' => $orderId,
            'protect-privacy' => $on ? 'true' : 'false',
            'reason' => $on ? 'Enabled by the account holder' : 'Disabled by the account holder',
        ]);
    }

    public function modifyContacts(string $orderId, string $contactId): array
    {
        return $this->post('domains/modify-contact.json', [
            'order-id' => $orderId,
            'reg-contact-id' => $contactId,
            'admin-contact-id' => $contactId,
            'tech-contact-id' => $contactId,
            'billing-contact-id' => $contactId,
        ]);
    }

    public function delete(string $orderId): array
    {
        return $this->post('domains/delete.json', ['order-id' => $orderId]);
    }

    /** .uk only: hands the domain to another registrar's IPS tag. */
    public function releaseUk(string $orderId, string $tag): array
    {
        return $this->post('domains/uk/release.json', ['order-id' => $orderId, 'new-tag' => strtoupper($tag)]);
    }

    /* ---------- Domains: changes that spend the balance ---------- */

    /** @param list<string> $nameservers */
    public function register(string $domain, int $years, array $nameservers, string $customerId, string $contactId, bool $privacy): array
    {
        return $this->post('domains/register.json', [
            'domain-name' => $domain,
            'years' => $years,
            'ns' => array_values($nameservers),
            'customer-id' => $customerId,
            'reg-contact-id' => $contactId,
            'admin-contact-id' => $contactId,
            'tech-contact-id' => $contactId,
            'billing-contact-id' => $contactId,
            'invoice-option' => 'NoInvoice',
            'protect-privacy' => $privacy ? 'true' : 'false',
        ]);
    }

    /** @param list<string> $nameservers */
    public function transfer(string $domain, string $authCode, array $nameservers, string $customerId, string $contactId, bool $privacy): array
    {
        return $this->post('domains/transfer.json', array_filter([
            'domain-name' => $domain,
            'auth-code' => $authCode,
            'ns' => $nameservers ? array_values($nameservers) : null,
            'customer-id' => $customerId,
            'reg-contact-id' => $contactId,
            'admin-contact-id' => $contactId,
            'tech-contact-id' => $contactId,
            'billing-contact-id' => $contactId,
            'invoice-option' => 'NoInvoice',
            'protect-privacy' => $privacy ? 'true' : 'false',
        ], fn ($v) => $v !== null));
    }

    /** $expiresEpoch is the current expiry from details(), which LogicBoxes checks to stop a double renewal. */
    public function renew(string $orderId, int $years, int $expiresEpoch): array
    {
        return $this->post('domains/renew.json', [
            'order-id' => $orderId,
            'years' => $years,
            'exp-date' => $expiresEpoch,
            'invoice-option' => 'NoInvoice',
        ]);
    }

    /* ---------- Customers and contacts ---------- */

    /** The customer id for this email, or null when the reseller has no such customer. */
    public function customerId(string $email): ?string
    {
        try {
            $customer = $this->get('customers/details.json', ['username' => $email]);
        } catch (RuntimeException $e) {
            if (preg_match('/not (be )?found|invalid|does not exist|no customer/i', $e->getMessage())) {
                return null;
            }

            throw $e;
        }

        $id = $customer['customerid'] ?? null;

        return $id !== null ? (string) $id : null;
    }

    /** @param array{name: string, company: string, email: string, address: string, city: string, state: string, country: string, zipcode: string, phone_cc: string, phone: string} $c */
    public function signupCustomer(array $c, string $password): string
    {
        $id = $this->request('post', 'customers/signup.json', [
            'username' => $c['email'],
            'passwd' => $password,
            'name' => $c['name'],
            'company' => $c['company'],
            'address-line-1' => $c['address'],
            'city' => $c['city'],
            'state' => $c['state'],
            'country' => $c['country'],
            'zipcode' => $c['zipcode'],
            'phone-cc' => $c['phone_cc'],
            'phone' => $c['phone'],
            'lang-pref' => 'en',
        ]);

        if (! is_scalar($id) || (string) $id === '') {
            throw new RuntimeException('The registrar did not return a customer id.');
        }

        return (string) $id;
    }

    /** @param array{name: string, company: string, email: string, address: string, city: string, state: string, country: string, zipcode: string, phone_cc: string, phone: string} $c */
    public function addContact(string $customerId, array $c): string
    {
        $id = $this->request('post', 'contacts/add.json', [
            'customer-id' => $customerId,
            'type' => 'Contact',
            'name' => $c['name'],
            'company' => $c['company'],
            'email' => $c['email'],
            'address-line-1' => $c['address'],
            'city' => $c['city'],
            'state' => $c['state'],
            'country' => $c['country'],
            'zipcode' => $c['zipcode'],
            'phone-cc' => $c['phone_cc'],
            'phone' => $c['phone'],
        ]);

        if (! is_scalar($id) || (string) $id === '') {
            throw new RuntimeException('The registrar did not return a contact id.');
        }

        return (string) $id;
    }

    /* ---------- DNS (the registrar's free DNS hosting) ---------- */

    /** Record type => the name LogicBoxes uses in its add-/delete- endpoints. */
    public const DNS_TYPES = ['A' => 'ipv4', 'AAAA' => 'ipv6', 'CNAME' => 'cname', 'MX' => 'mx', 'TXT' => 'txt'];

    /** Turns on DNS hosting for the order. Harmless when it is already on. */
    public function activateDns(string $orderId): array
    {
        return $this->post('dns/activate.json', ['order-id' => $orderId]);
    }

    /** @return list<array{type: string, host: string, value: string, ttl: int, priority: ?int}> */
    public function dnsRecords(string $domain, string $type): array
    {
        $result = $this->get('dns/manage/search-records.json', ['domain-name' => $domain, 'type' => $type, 'no-of-records' => 50, 'page-no' => 1]);

        return collect($result)
            ->filter(fn ($row, $key) => is_numeric($key) && is_array($row))
            ->map(fn (array $row) => [
                'type' => strtoupper((string) ($row['type'] ?? $type)),
                'host' => (string) ($row['host'] ?? ''),
                'value' => (string) ($row['value'] ?? ''),
                'ttl' => (int) ($row['timetolive'] ?? 0),
                'priority' => isset($row['priority']) && is_numeric($row['priority']) ? (int) $row['priority'] : null,
            ])
            ->values()->all();
    }

    public function addDnsRecord(string $domain, string $type, string $host, string $value, int $ttl, ?int $priority = null): array
    {
        return $this->post('dns/manage/add-'.self::DNS_TYPES[$type].'-record.json', array_filter([
            'domain-name' => $domain,
            'host' => $host,
            'value' => $value,
            'ttl' => $ttl,
            'priority' => $type === 'MX' ? ($priority ?? 10) : null,
        ], fn ($v) => $v !== null));
    }

    public function deleteDnsRecord(string $domain, string $type, string $host, string $value): array
    {
        return $this->post('dns/manage/delete-'.self::DNS_TYPES[$type].'-record.json', ['domain-name' => $domain, 'host' => $host, 'value' => $value]);
    }

    /* ---------- Transport ---------- */

    private function get(string $path, array $params): array
    {
        $result = $this->request('get', $path, $params);

        if (! is_array($result)) {
            throw new RuntimeException('Registrar returned an unexpected answer.');
        }

        return $result;
    }

    private function post(string $path, array $params): array
    {
        $result = $this->request('post', $path, $params);

        return is_array($result) ? $result : ['result' => $result];
    }

    /**
     * LogicBoxes repeats a key for list values (ns=a&ns=b), which PHP's own encoding does not,
     * and answers with JSON that may be a bare number or string.
     */
    private function request(string $method, string $path, array $params): mixed
    {
        $query = $this->encode([
            'auth-userid' => $this->registrar->reseller_id,
            'api-key' => $this->registrar->api_key,
            ...$params,
        ]);

        try {
            $http = Http::withUserAgent('CarrotHostPanel/1.0')->timeout($method === 'post' ? 90 : 30);
            /** @var Response $response */
            $response = $method === 'post'
                ? $http->withBody($query, 'application/x-www-form-urlencoded')->post("https://httpapi.com/api/{$path}")
                : $http->get("https://httpapi.com/api/{$path}?{$query}");
        } catch (ConnectionException) {
            // The exception text includes the URL, and the URL carries the key.
            throw new RuntimeException('Could not reach httpapi.com.');
        }

        if ($response->status() === 403 && str_contains($response->body(), 'Cloudflare')) {
            throw new RuntimeException('httpapi.com is blocking this server\'s IP address. Ask the registrar to allow it.');
        }

        $result = $response->json();
        $failed = is_array($result) && (
            strtolower((string) ($result['status'] ?? '')) === 'error'
            || strtolower((string) ($result['actionstatus'] ?? '')) === 'failed'
        );

        if (! $response->successful() || $failed || ($result === null && trim($response->body()) !== 'null')) {
            $message = is_array($result) ? ($result['message'] ?? $result['actionstatusdesc'] ?? $result['error'] ?? null) : null;

            throw new RuntimeException($message ? "Registrar error: {$message}" : "Registrar API returned HTTP {$response->status()}.");
        }

        return $result;
    }

    private function encode(array $params): string
    {
        $parts = [];
        foreach ($params as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                $parts[] = rawurlencode((string) $key).'='.rawurlencode(is_bool($item) ? ($item ? 'true' : 'false') : (string) $item);
            }
        }

        return implode('&', $parts);
    }
}
