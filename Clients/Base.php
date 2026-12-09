<?php
namespace Practo\CommunicatorBundle\Clients;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class Base
{
    protected $_domain;
    protected $request;

    /**
     * Per-service auth (PLAT-2408). Off by default, so the HTTP calls keep
     * signing with the global communicator.api.secret and send no `service`
     * header until the consuming app sets communicator.api.use_service_auth.
     */
    protected $_useServiceAuth = false;
    protected $_serviceAuthName;
    protected $_serviceAuthSecretKey;

    /**
     * @param bool   $enabled       communicator.api.use_service_auth
     * @param string $appName       communicator.api.app_name, sent as the `service` header
     * @param string $serviceSecret communicator.api.v2_secret, this app's own signing key
     * @param string|null $serviceName communicator.api.service_name, sent as the
     *                                 `service` header instead of $appName when set
     */
    public function setServiceAuth($enabled, $appName, $serviceSecret, $serviceName = null)
    {
        $this->_useServiceAuth = filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
        if (!$this->_useServiceAuth) {
            return;
        }

        if (empty($serviceSecret)) {
            throw new \InvalidArgumentException(
                'communicator.api.use_service_auth is enabled but communicator.api.v2_secret is empty'
            );
        }

        // service_name lets an app sign as the name communicator already has a
        // key for (e.g. DOSE) without changing app_name, which is also written
        // into queued jobs and drives communicator's categories. Communicator
        // validates the name itself, so it is not limited to getValidAppName.
        $serviceName = trim((string) $serviceName);
        $this->_serviceAuthName = $serviceName !== ''
            ? strtoupper($serviceName)
            : Helper::getValidAppName($appName);
        $this->_serviceAuthSecretKey = $serviceSecret;
    }

    /**
     * Client for communicator's nonce + X-AUTH-TOKEN endpoints.
     *
     * With service auth enabled, the request carries the `service` header and is
     * signed with this app's own key. Otherwise it behaves as before: no header,
     * signed with the key passed in (the global API secret).
     *
     * @param string $legacySecretKey
     *
     * @return CommunicatorClient
     */
    protected function createCommunicatorClient($legacySecretKey)
    {
        if ($this->_useServiceAuth) {
            return new CommunicatorClient(
                $this->getCommunicatorUri(),
                $this->_serviceAuthSecretKey,
                $this->_serviceAuthName
            );
        }

        return new CommunicatorClient($this->getCommunicatorUri(), $legacySecretKey);
    }

    public function setRequest(RequestStack $requestStack)
    {
        $this->request = $requestStack->getCurrentRequest();
        if ($this->request instanceof Request) {
            $this->_domain = $this->request->getSchemeAndHttpHost();
        }
    }

    public function setDomain($domain=null)
    {
        $this->_domain = $domain;
    }

    public function getCommunicatorUri() {
        $domain = $this->_domain;
        $parts = parse_url($domain);
        $host_parts = explode('.', $parts['host']);
        $subdomain = $host_parts[0];
        $subdomain = explode('-', $subdomain);
        $uri = $parts['scheme'] . '://communicator';
        if (isset($subdomain[1])) {
            $uri .= '-' . $subdomain[1];
        }

        $uri .= '.' . $host_parts[1] . '.' . $host_parts[2];
        return $uri;
    }
}
