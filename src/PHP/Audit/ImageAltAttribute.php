<?php
namespace StatuteSeo\Audit;

/**
 * Decides whether an img tag lacks an alt attribute.
 *
 * An empty alt (alt="") is the W3C way to mark an image as decorative so
 * screen readers skip it, so only a missing attribute counts as missing alt
 * text. Used by the per-post audit check and the site-wide audit.
 *
 * @since 1.0.0
 */
class ImageAltAttribute {

    /**
     * Whether an img tag has no alt attribute at all.
     *
     * @since 1.0.0
     *
     * @param string $img_tag Opening img tag.
     *
     * @return bool True when the alt attribute is absent; false when it is present, even if empty.
     */
    public static function is_missing( string $img_tag ): bool {
        return ! preg_match( '/\salt(?:\s*=|[\s\/>])/i', $img_tag );
    }
}
