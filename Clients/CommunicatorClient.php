<?php

namespace Practo\CommunicatorBundle\Clients;

class CommunicatorClient {
    private $_communicator_base_uri;
    private $_communicator_api_key;
    private $_service;

    /**
     * @param string      $communicator_base_uri
     * @param string      $communicator_api_key  Secret used to sign X-AUTH-TOKEN
     * @param string|null $service               When set, sent as the `service` header so
     *                                           communicator verifies the token against this
     *                                           service's own signing key instead of the
     *                                           global API key.
     */
    public function __construct($communicator_base_uri, $communicator_api_key, $service = null) {
        $this->_communicator_base_uri = $communicator_base_uri;
        $this->_communicator_api_key = $communicator_api_key;
        $this->_service = $service;
    }

    /**
     * Adds the `service` header when a service name was given.
     *
     * @param array $headers
     *
     * @return array
     */
    private function addServiceHeader(array $headers) {
        if (!empty($this->_service)) {
            $headers[] = 'service: '.$this->_service;
        }

        return $headers;
    }

    public function generateNonce(){
        return time() . '|' . substr(str_shuffle(
            str_repeat('abcdefghijklmnopqrstuvwxyz0123456789', 3)), 0, 20);
    }

    public function get($endpoint, $request_params) {
        $nonce = $this->generateNonce();
        $communicatorBaseUri = $this->_communicator_base_uri;
        $api_secret_key = $this->_communicator_api_key;
        $auth_token = hash('sha256', $api_secret_key.$nonce);

        $ch = curl_init();
        $api_url = $communicatorBaseUri.$endpoint . "?" . http_build_query($request_params);

        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'GET');
        curl_setopt ($ch , CURLOPT_RETURNTRANSFER , 1 );
        $headers = $this->addServiceHeader(array(
            'nonce: '.$nonce,
            'X-AUTH-TOKEN: '.$auth_token
        ));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $featureSet = curl_exec($ch);
        $responseCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errorMessage = '';

        if (false !== $featureSet) {
            $featureSet = json_decode($featureSet, True);
            if($responseCode === 200){
                $result = $featureSet['result'];
                return $result;
            }
            else{
                $errorMessage = $responseCode.': '. $featureSet['message'];
            }
        }
        else{
            $errorMessage = curl_error($ch);
        }

        curl_close($ch);
        if($errorMessage){
            throw new \Exception($errorMessage);
        }
    }

    public function post($endpoint, $request_params, $json_encode_params = true) {
        $communicatorBaseUri = $this->_communicator_base_uri;
        $api_url = $communicatorBaseUri.$endpoint;
        $headers = $json_encode_params ? array_merge(
            $this->getAuthHeaders(),
            [
                'Content-type: application/json',
            ]
        ) : $this->getAuthHeaders();

        return $this->makeCurlRequest(
            $api_url,
            'POST',
            $headers,
            $json_encode_params ? json_encode($request_params) : $request_params
        );
    }

    public function patch(
        $endpoint,
        $request_params,
        $headers
    ) {
        $communicatorBaseUri = $this->_communicator_base_uri;
        $api_url = $communicatorBaseUri.$endpoint;

        return $this->makeCurlRequest(
            $api_url,
            'PATCH',
            $headers,
            $request_params
        );
    }

    private function makeCurlRequest(
        $api_url,
        $method,
        $headers,
        $request_params
    ) {
        $ch = curl_init($api_url);

        switch($method) {
        case 'POST':
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $request_params);
            break;

        case 'PATCH':
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $request_params);
            break;
        }

        curl_setopt ($ch , CURLOPT_RETURNTRANSFER , 1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $featureSet = curl_exec($ch);
        $responseCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errorMessage = '';

        if (false !== $featureSet) {
            $featureSet = json_decode($featureSet, True);
            if($responseCode === 200){
                $result = isset($featureSet['result']) ? $featureSet['result'] : $featureSet;
                return $result;
            }
            else{
                $errorMessage = $responseCode.': '. $featureSet['message'];
            }
        }
        else{
            $errorMessage = curl_error($ch);
        }

        curl_close($ch);
        if($errorMessage){
            throw new \Exception($errorMessage);
        }
    }

    public function getAuthHeaders() {
        $api_secret_key = $this->_communicator_api_key;
        $nonce = $this->generateNonce();
        $auth_token = hash('sha256', $api_secret_key.$nonce);

        return $this->addServiceHeader(array(
            'nonce: '.$nonce,
            'X-AUTH-TOKEN: '.$auth_token,
        ));
    }
}
