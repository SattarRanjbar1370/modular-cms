<?php

namespace App\Support;

final class PermissionCatalog
{
    /**
     * @return list<array{slug: string, domain: string, action: string, description: string, is_owner_only: bool, is_future: bool}>
     */
    public static function definitions(): array
    {
        $actions = [
            'users' => ['view', 'create', 'update', 'delete', 'suspend'],
            'agents' => ['view', 'create', 'update', 'delete', 'suspend'],
            'roles' => ['view', 'create', 'update', 'delete', 'assign'],
            'permissions' => ['view', 'assign'],
            'tokens' => ['view', 'create', 'revoke', 'rotate'],
            'sessions' => ['view', 'revoke'],
            'posts' => ['view', 'view-drafts', 'create', 'update', 'update-own', 'update-others', 'update-published', 'submit-review', 'delete', 'restore', 'force-delete', 'approve', 'publish', 'schedule', 'unpublish', 'revisions-view', 'revisions-restore', 'seo-update'],
            'pages' => ['view', 'view-drafts', 'create', 'update', 'update-own', 'update-others', 'update-published', 'submit-review', 'delete', 'restore', 'force-delete', 'approve', 'publish', 'schedule', 'unpublish', 'revisions-view', 'revisions-restore', 'seo-update', 'homepage'],
            'categories' => ['view', 'create', 'update', 'delete', 'restore', 'seo-update'],
            'tags' => ['view', 'create', 'update', 'delete', 'restore', 'seo-update'],
            'media' => ['view', 'create', 'update', 'delete'],
            'gallery' => ['view', 'create', 'update', 'delete', 'publish'],
            'comments' => ['view', 'create', 'update', 'delete', 'approve'],
            'messages' => ['view', 'create', 'update', 'delete', 'approve'],
            'themes' => ['view', 'create', 'update', 'delete', 'publish'],
            'menus' => ['view', 'create', 'update', 'delete'],
            'settings' => ['view', 'update'],
            'analytics' => ['view', 'export'],
            'audit' => ['view', 'export'],
            'backup' => ['view', 'create', 'restore', 'delete'],
            'recovery' => ['view', 'execute'],
            'updates' => ['view', 'create', 'execute', 'rollback'],
            'diagnostics' => ['view', 'execute'],
            'system' => ['view', 'manage', 'manage-owner', 'transfer-ownership'],
        ];
        $futureDomains = ['media', 'gallery', 'comments', 'messages', 'themes', 'menus', 'analytics', 'audit', 'backup', 'recovery', 'updates', 'diagnostics'];
        $ownerOnly = ['system.manage-owner', 'system.transfer-ownership'];
        $definitions = [];

        foreach ($actions as $domain => $domainActions) {
            foreach ($domainActions as $action) {
                $slug = $domain.'.'.$action;
                $definitions[] = [
                    'slug' => $slug,
                    'domain' => $domain,
                    'action' => $action,
                    'description' => sprintf('%s %s access', ucfirst($action), $domain),
                    'is_owner_only' => in_array($slug, $ownerOnly, true),
                    'is_future' => in_array($domain, $futureDomains, true),
                ];
            }
        }

        return $definitions;
    }

    /**
     * @return list<array{name: string, slug: string, subject_type: string, is_system: bool, is_owner_role: bool, patterns: list<string> }>
     */
    public static function roles(): array
    {
        return [
            ['name' => 'Owner', 'slug' => 'owner', 'subject_type' => 'human', 'is_system' => true, 'is_owner_role' => true, 'patterns' => ['*']],
            ['name' => 'Administrator', 'slug' => 'administrator', 'subject_type' => 'human', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['users.*', 'agents.*', 'roles.*', 'permissions.*', 'tokens.*', 'sessions.*', 'audit.view', 'system.view']],
            ['name' => 'Manager', 'slug' => 'manager', 'subject_type' => 'human', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['users.view', 'users.update', 'agents.view', 'agents.update', 'roles.view', 'permissions.view', 'tokens.view', 'tokens.revoke', 'sessions.view', 'sessions.revoke', 'audit.view']],
            ['name' => 'Editor', 'slug' => 'editor', 'subject_type' => 'human', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'posts.view-drafts', 'posts.create', 'posts.update-own', 'posts.submit-review', 'pages.view', 'pages.view-drafts', 'pages.create', 'pages.update-own', 'pages.submit-review', 'categories.view', 'tags.view', 'media.view']],
            ['name' => 'Author', 'slug' => 'author', 'subject_type' => 'human', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'posts.view-drafts', 'posts.create', 'posts.update-own', 'posts.submit-review', 'pages.view', 'pages.view-drafts', 'pages.create', 'pages.update-own', 'pages.submit-review', 'categories.view', 'tags.view']],
            ['name' => 'Viewer', 'slug' => 'viewer', 'subject_type' => 'human', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'pages.view', 'categories.view', 'media.view', 'analytics.view']],
            ['name' => 'Agent Administrator', 'slug' => 'agent-administrator', 'subject_type' => 'agent', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['agents.view', 'tokens.view', 'tokens.create', 'tokens.revoke', 'audit.view', 'system.view']],
            ['name' => 'Agent Site Manager', 'slug' => 'agent-site-manager', 'subject_type' => 'agent', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'posts.view-drafts', 'posts.update-others', 'posts.update-published', 'posts.delete', 'posts.restore', 'pages.view', 'pages.view-drafts', 'pages.update-others', 'pages.update-published', 'pages.delete', 'pages.restore', 'categories.*', 'tags.*', 'media.*', 'comments.*', 'messages.*', 'settings.view']],
            ['name' => 'Agent Content Manager', 'slug' => 'agent-content-manager', 'subject_type' => 'agent', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'posts.view-drafts', 'posts.create', 'posts.update-own', 'posts.submit-review', 'pages.view', 'pages.view-drafts', 'pages.create', 'pages.update-own', 'pages.submit-review', 'categories.view', 'categories.create', 'categories.update', 'tags.view', 'tags.create', 'tags.update']],
            ['name' => 'Agent Content Publisher', 'slug' => 'agent-content-publisher', 'subject_type' => 'agent', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'posts.view-drafts', 'posts.approve', 'posts.publish', 'posts.schedule', 'posts.unpublish', 'pages.view', 'pages.view-drafts', 'pages.approve', 'pages.publish', 'pages.schedule', 'pages.unpublish', 'comments.view', 'comments.approve']],
            ['name' => 'Agent Content Creator', 'slug' => 'agent-content-creator', 'subject_type' => 'agent', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'posts.view-drafts', 'posts.create', 'posts.update-own', 'posts.submit-review', 'pages.view', 'pages.view-drafts', 'pages.create', 'pages.update-own', 'pages.submit-review']],
            ['name' => 'Agent Observer', 'slug' => 'agent-observer', 'subject_type' => 'agent', 'is_system' => true, 'is_owner_role' => false, 'patterns' => ['posts.view', 'pages.view', 'analytics.view', 'diagnostics.view']],
        ];
    }

    public static function matches(string $pattern, string $slug): bool
    {
        return $pattern === '*' || $pattern === $slug
            || (str_ends_with($pattern, '.*') && str_starts_with($slug, substr($pattern, 0, -1)));
    }
}
