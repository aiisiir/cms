<?php

namespace App\Support;

/**
 * The per-request Content-Security-Policy nonce. SecurityHeaders creates one for every request and
 * binds it in the container; whatever renders the page resolves that same instance. The same value goes into the CSP header (SecurityHeaders
 * middleware) and onto every inline <script>/<style> the template authors write, so those run while
 * injected inline code from other sources stays blocked.
 */
final class CspNonce
{
    public readonly string $value;

    /** Set by the page renderer for a full-HTML (document) template: its author owns the page, so style="" attributes may be used (scripts still need the nonce). */
    public bool $styleAttributes = false;

    /** Set by the page renderer from the template's "inline events" tick: onclick="…" attributes may run (a risk the super admin confirmed in the panel). */
    public bool $inlineEvents = false;

    /** Set by the page renderer from the site settings: external hosts (CDNs) scripts may load from (the super admin confirmed the risk in the panel). */
    public array $scriptHosts = [];

    public function __construct()
    {
        $this->value = base64_encode(random_bytes(16));
    }

    /**
     * Adds nonce="..." to every <script> and <style> opening tag that has none yet.
     *
     * shortcut: a regex, not an HTML parser; a "<script" inside an attribute value would be stamped too
     * (harmless). Upgrade to a DOM pass if templates ever need to be validated, not just stamped.
     */
    public function stamp(string $html): string
    {
        return (string) preg_replace('/<(script|style)\b(?![^>]*\snonce=)/i', '<$1 nonce="'.$this->value.'"', $html);
    }
}
