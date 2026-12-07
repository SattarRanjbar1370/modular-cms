<?php

namespace App\Support;

final class CoreSettingsCatalog
{
    /** @return list<array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            ['namespace' => 'site', 'key' => 'site.title', 'type' => 'string', 'default' => 'Modular CMS', 'rules' => ['required', 'string', 'max:255'], 'description' => 'Public site title.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.url', 'type' => 'url', 'default' => 'http://localhost', 'rules' => ['required', 'url', 'max:2048'], 'description' => 'Canonical public site URL.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.description', 'type' => 'text', 'default' => 'A lightweight, modular and open-source content management system.', 'rules' => ['required', 'string', 'max:1000'], 'description' => 'Public site description.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.locale', 'type' => 'string', 'default' => 'en', 'rules' => ['required', 'string', 'max:20'], 'description' => 'Default site locale.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.timezone', 'type' => 'timezone', 'default' => 'UTC', 'rules' => ['required', 'timezone'], 'description' => 'Default site timezone.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.contact.email', 'type' => 'email', 'default' => null, 'rules' => ['nullable', 'email', 'max:255'], 'description' => 'Public contact email.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.contact.phone', 'type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'max:50'], 'description' => 'Public contact phone.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'site', 'key' => 'site.active', 'type' => 'boolean', 'default' => true, 'rules' => ['required', 'boolean'], 'description' => 'Whether the public site is active.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'seo', 'key' => 'seo.title_suffix', 'type' => 'string', 'default' => '', 'rules' => ['nullable', 'string', 'max:160'], 'description' => 'Optional SEO title suffix.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'seo', 'key' => 'seo.description', 'type' => 'text', 'default' => '', 'rules' => ['nullable', 'string', 'max:320'], 'description' => 'Base SEO description.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'seo', 'key' => 'seo.robots', 'type' => 'string', 'default' => 'index,follow', 'rules' => ['required', 'string', 'regex:/^(index|noindex),(follow|nofollow)$/'], 'description' => 'Base robots directive.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'seo', 'key' => 'seo.default_og_image', 'type' => 'url', 'default' => null, 'rules' => ['nullable', 'url:http,https', 'max:2048'], 'description' => 'Default Open Graph image URL.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'seo', 'key' => 'seo.robots_txt', 'type' => 'text', 'default' => '', 'rules' => ['nullable', 'string', 'max:10000'], 'description' => 'Custom plain-text robots.txt directives.', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'media', 'key' => 'media.max_upload_mb', 'type' => 'integer', 'default' => 20, 'rules' => ['required', 'integer', 'min:1', 'max:100'], 'description' => 'Maximum size of a single media upload in megabytes.', 'is_public' => false, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'media', 'key' => 'media.storage_quota_mb', 'type' => 'integer', 'default' => 2048, 'rules' => ['required', 'integer', 'min:64', 'max:1048576'], 'description' => 'Maximum media library storage in megabytes.', 'is_public' => false, 'is_sensitive' => false, 'is_protected' => false],
            ['namespace' => 'core', 'key' => 'core.operator_note', 'type' => 'text', 'default' => null, 'rules' => ['nullable', 'string', 'max:2000'], 'description' => 'Private operator note for the installation owner.', 'is_public' => false, 'is_sensitive' => false, 'is_protected' => false],
        ];
    }
}
