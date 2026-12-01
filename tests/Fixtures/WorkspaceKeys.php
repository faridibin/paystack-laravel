<?php

namespace Tests\Fixtures;

/**
 * Stand-in for the app's own storage of each workspace's key.
 */
final class WorkspaceKeys
{
    public const WORKSPACE_A = 'sk_live_workspaceA111';
    public const WORKSPACE_B = 'sk_live_workspaceB222';

    public static array $keys = [
        1 => self::WORKSPACE_A,
        2 => self::WORKSPACE_B
    ];

    /**
     * Get the secret key stored for a workspace.
     *
     * @param int $workspaceId The workspace id
     * @return string
     */
    public static function for(int $workspaceId): string
    {
        return self::$keys[$workspaceId];
    }
}
