<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Framework\Data\Form\Element\AbstractElement;

class ServerConfig extends Fieldset
{
    public function render(AbstractElement $element): string
    {
        $html = $this->_getHeaderHtml($element);
        $html .= $this->_renderSnippets();
        $html .= $this->_getFooterHtml($element);

        return $html;
    }

    private function _renderSnippets(): string
    {
        $nginx = htmlspecialchars($this->_getNginxSnippet(), ENT_QUOTES);
        $apache = htmlspecialchars($this->_getApacheSnippet(), ENT_QUOTES);

        return <<<HTML
<tr id="row_server_config_nginx">
    <td colspan="4">
        <div style="padding: 1rem 0;">
            <p style="margin-bottom:0.5rem; font-weight:600;">Nginx — content negotiation (optional, alternative to &lt;picture&gt; tags)</p>
            <p style="margin-bottom:0.5rem; color:#666; font-size:0.875rem;">
                Add this map + location block so Nginx transparently serves <code>.webp</code>/<code>.avif</code>
                variants when the browser sends a matching <code>Accept</code> header.
                Disable the <em>Enable &lt;picture&gt; Tags</em> option above if you use this approach.
            </p>
            <textarea rows="14" cols="80" readonly style="width:100%;font-family:monospace;font-size:0.8rem;background:#f8f8f8;border:1px solid #ccc;padding:0.5rem;">{$nginx}</textarea>
        </div>
        <div style="padding: 1rem 0; border-top: 1px solid #e3e3e3;">
            <p style="margin-bottom:0.5rem; font-weight:600;">Apache / .htaccess — content negotiation</p>
            <p style="margin-bottom:0.5rem; color:#666; font-size:0.875rem;">
                Add this to your <code>pub/.htaccess</code> (requires <code>mod_rewrite</code> and <code>mod_headers</code>).
            </p>
            <textarea rows="14" cols="80" readonly style="width:100%;font-family:monospace;font-size:0.8rem;background:#f8f8f8;border:1px solid #ccc;padding:0.5rem;">{$apache}</textarea>
        </div>
    </td>
</tr>
HTML;
    }

    private function _getNginxSnippet(): string
    {
        return <<<'NGINX'
# Add inside your http {} block (or a shared conf.d file):
map $http_accept $webp_suffix {
    default        "";
    "~*image/avif" ".avif";
    "~*image/webp" ".webp";
}

# Inside your server {} block, before the Magento location rules:
location ~* ^/media/catalog/.*\.(jpe?g|png|gif)$ {
    add_header Vary Accept;
    add_header Cache-Control "public, max-age=31536000, immutable";

    # Try avif first, then webp, then the original
    try_files $uri$webp_suffix $uri =404;
}
NGINX;
    }

    private function _getApacheSnippet(): string
    {
        return <<<'APACHE'
# Add inside <Directory pub/> or pub/.htaccess:
<IfModule mod_rewrite.c>
    RewriteEngine On

    # Serve AVIF if accepted and file exists
    RewriteCond %{HTTP_ACCEPT} image/avif
    RewriteCond %{REQUEST_FILENAME}\.avif -f
    RewriteRule ^(.+)\.(jpe?g|png|gif)$ $1.$2.avif [T=image/avif,E=avif:1,L]

    # Serve WebP if accepted and file exists
    RewriteCond %{HTTP_ACCEPT} image/webp
    RewriteCond %{REQUEST_FILENAME}\.webp -f
    RewriteRule ^(.+)\.(jpe?g|png|gif)$ $1.$2.webp [T=image/webp,E=webp:1,L]
</IfModule>

<IfModule mod_headers.c>
    Header append Vary Accept env=avif
    Header append Vary Accept env=webp
</IfModule>

<IfModule mod_expires.c>
    ExpiresByType image/avif "access plus 1 year"
    ExpiresByType image/webp "access plus 1 year"
</IfModule>
APACHE;
    }
}
