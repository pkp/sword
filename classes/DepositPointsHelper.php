<?php

/**
 * @file classes/DepositPointsHelper.php
 *
 * Copyright (c) 2003-2026 Simon Fraser University
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class DepositPointsHelper
 *
 * @brief Deposit points Helper class
 */

namespace APP\plugins\generic\sword\classes;

use APP\core\Application;

require_once __DIR__ . '/../libs/swordappv2/swordappclient.php';

class DepositPointsHelper
{
    /**
     * Resolve a service document URL using SWORD auto-discovery, returning the given URL if none is found
     */
    public static function resolveServiceDocumentUrl(string $url): string
    {
        try {
            $client = Application::get()->getHttpClient();
            $response = $client->request('GET', $url);
            $matches = null;
            // Attempt to match one of the service point auto-discovery link forms specified at:
            // http://swordapp.github.io/SWORDv2-Profile/SWORDProfile.html#autodiscovery
            if (preg_match('/<html:link\s+rel="(sword|http:\/\/purl.org\/net\/sword\/discovery\/service-document)"\s+href="([^"]+)"\s*[\/]?>/i', $response->getBody(), $matches)) {
                return $matches[2];
            }
        } catch (\Throwable) {
            // In case of any error, just return the provided URL.
            return $url;
        }
        return $url;
    }

    /**
     * Connects to a SWORD server and returns a list of collection titles keyed by collection URL.
     * If the server can't be read, a single entry with the URL "#" describes the problem.
     */
    public static function loadCollectionsFromServer(string $url, ?string $username, ?string $password, ?string $apikey = null): array
    {
        $depositPoints = [];
        $clientOpts = $apikey ? [CURLOPT_HTTPHEADER => ['X-Ojs-Sword-Api-Token:' . $apikey]] : [];
        $client = new \SWORDAPPClient($clientOpts);
        try {
            $doc = $client->servicedocument($url, $username, $password, '');
        } catch (\Exception) {
            return ['#' => __('plugins.generic.sword.serviceDocumentError')];
        }
        if ($doc->sac_status != 200) {
            return ['#' => __('plugins.generic.sword.accessDenied')];
        }
        if (is_array($doc->sac_workspaces)) {
            foreach ($doc->sac_workspaces as $workspace) {
                if (is_array($workspace->sac_collections)) {
                    foreach ($workspace->sac_collections as $collection) {
                        $depositPoints["{$collection->sac_href}"] = "{$collection->sac_colltitle}";
                    }
                }
            }
        }
        return $depositPoints;
    }
}
