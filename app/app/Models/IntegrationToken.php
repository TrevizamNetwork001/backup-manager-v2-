<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationToken extends Model
{
    public const SCOPE_READ = 'read';

    public const SCOPE_READ_EXTENDED = 'read_extended';

    public const SCOPE_READ_ADMIN = 'read_admin';

    public const SCOPE_READ_ARTIFACTS = 'read_artifacts';

    public const SCOPE_READ_ALL = 'read_all';

    protected $fillable = ['name', 'token_hash', 'scope', 'expires_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return array{0: string, 1: self} */
    public static function issue(string $name, ?int $days = null, string $scope = self::SCOPE_READ_ALL): array
    {
        if (! in_array($scope, [self::SCOPE_READ, self::SCOPE_READ_EXTENDED, self::SCOPE_READ_ADMIN,
            self::SCOPE_READ_ARTIFACTS, self::SCOPE_READ_ALL], true)) {
            throw new \InvalidArgumentException('Escopo de integração inválido.');
        }

        $plain = ($scope === self::SCOPE_READ ? 'bmiv1_' : 'bmiv2_').bin2hex(random_bytes(32));
        $record = self::create([
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'scope' => $scope,
            'expires_at' => $days === null ? null : now()->addDays($days),
        ]);

        return [$plain, $record];
    }

    public function revoke(): void
    {
        if ($this->revoked_at === null) {
            $this->forceFill(['revoked_at' => now()])->save();
        }
    }
}
