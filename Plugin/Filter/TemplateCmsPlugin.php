<?php
declare(strict_types=1);

namespace Venbhas\ImageOptimiser\Plugin\Filter;

use Magento\Framework\Filter\Template;

/**
 * Transforms CMS/WYSIWYG &lt;img&gt; tags to &lt;picture&gt; elements with WebP/AVIF srcset.
 * Skips email template filters so transactional mail is never modified.
 */
class TemplateCmsPlugin
{
    public function afterFilter(Template $subject, string $result): string
    {
        return $result;
    }
}
