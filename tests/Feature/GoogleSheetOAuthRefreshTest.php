<?php

namespace Tests\Feature;

use App\Exceptions\GoogleSheetException;
use App\Models\User;
use App\Services\Google\GoogleSheetService;
use Google\Client;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Sheets;
use Google\Service\Sheets\Resource\SpreadsheetsValues;
use Google\Service\Sheets\ValueRange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GoogleSheetOAuthRefreshTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_expired_oauth_token_computes_zero_expires_in_and_refreshes_token(): void
    {
        $user = User::create([
            'email' => 'oauth-user@itbad.ac.id',
            'name' => 'OAuth User',
            'google_id' => 'gid-oauth-1',
            'google_sheets_access_token' => 'expired-access-token',
            'google_sheets_refresh_token' => 'valid-refresh-token',
            'google_sheets_token_expires_at' => now()->subHours(2),
        ]);

        $mockClient = Mockery::mock(Client::class);
        $mockClient->shouldReceive('setAccessToken')
            ->once()
            ->withArgs(function (array $token) {
                return $token['access_token'] === 'expired-access-token'
                    && $token['expires_in'] === 0;
            });
        $mockClient->shouldReceive('isAccessTokenExpired')->andReturn(true);
        $mockClient->shouldReceive('fetchAccessTokenWithRefreshToken')
            ->once()
            ->with('valid-refresh-token')
            ->andReturn([
                'access_token' => 'fresh-access-token',
                'expires_in' => 3600,
            ]);
        $mockClient->shouldReceive('setAccessToken')
            ->once()
            ->withArgs(function (array $token) {
                return $token['access_token'] === 'fresh-access-token';
            });

        $service = new class($mockClient) extends GoogleSheetService {
            public function __construct(private Client $fakeClient) {}

            protected function makeOAuthClient(): Client
            {
                return $this->fakeClient;
            }
        };

        $sheets = $service->createUserOAuthService($user);

        $this->assertInstanceOf(Sheets::class, $sheets);
        $this->assertSame('fresh-access-token', $user->fresh()->google_sheets_access_token);
        $this->assertTrue($user->fresh()->google_sheets_token_expires_at->isFuture());
    }

    public function test_revoked_refresh_token_throws_401_google_sheet_exception(): void
    {
        $user = User::create([
            'email' => 'revoked@itbad.ac.id',
            'name' => 'Revoked User',
            'google_id' => 'gid-revoked-1',
            'google_sheets_access_token' => 'expired-access-token',
            'google_sheets_refresh_token' => 'revoked-refresh-token',
            'google_sheets_token_expires_at' => now()->subMinutes(10),
        ]);

        $mockClient = Mockery::mock(Client::class);
        $mockClient->shouldReceive('setAccessToken')->once();
        $mockClient->shouldReceive('isAccessTokenExpired')->andReturn(true);
        $mockClient->shouldReceive('fetchAccessTokenWithRefreshToken')
            ->once()
            ->with('revoked-refresh-token')
            ->andReturn([
                'error' => 'invalid_grant',
                'error_description' => 'Token has been expired or revoked.',
            ]);

        $service = new class($mockClient) extends GoogleSheetService {
            public function __construct(private Client $fakeClient) {}

            protected function makeOAuthClient(): Client
            {
                return $this->fakeClient;
            }
        };

        $this->expectException(GoogleSheetException::class);
        $this->expectExceptionCode(401);

        $service->createUserOAuthService($user);
    }

    public function test_expired_token_without_refresh_token_throws_401_google_sheet_exception(): void
    {
        $user = User::create([
            'email' => 'norefresh@itbad.ac.id',
            'name' => 'No Refresh User',
            'google_id' => 'gid-norefresh-1',
            'google_sheets_access_token' => 'expired-access-token',
            'google_sheets_refresh_token' => null,
            'google_sheets_token_expires_at' => now()->subMinutes(5),
        ]);

        $mockClient = Mockery::mock(Client::class);
        $mockClient->shouldReceive('setAccessToken')->once();
        $mockClient->shouldReceive('isAccessTokenExpired')->andReturn(true);

        $service = new class($mockClient) extends GoogleSheetService {
            public function __construct(private Client $fakeClient) {}

            protected function makeOAuthClient(): Client
            {
                return $this->fakeClient;
            }
        };

        $this->expectException(GoogleSheetException::class);
        $this->expectExceptionCode(401);

        $service->createUserOAuthService($user);
    }

    public function test_fetch_sheet_rows_automatically_retries_once_on_401(): void
    {
        $user = User::create([
            'email' => 'retry@itbad.ac.id',
            'name' => 'Retry User',
            'google_id' => 'gid-retry-1',
            'google_sheets_access_token' => 'stale-token',
            'google_sheets_refresh_token' => 'good-refresh-token',
            'google_sheets_token_expires_at' => now()->addMinutes(30),
        ]);

        $staleValuesResource = Mockery::mock(SpreadsheetsValues::class);
        $staleValuesResource->shouldReceive('get')
            ->once()
            ->andThrow(new GoogleServiceException('Request had invalid authentication credentials.', 401));

        $staleSheets = Mockery::mock(Sheets::class);
        $staleSheets->spreadsheets_values = $staleValuesResource;

        $freshValuesResource = Mockery::mock(SpreadsheetsValues::class);
        $freshValuesResource->shouldReceive('get')
            ->once()
            ->andReturn(new ValueRange(['values' => [['NIM', 'Nama', 'Prodi']]]));

        $freshSheets = Mockery::mock(Sheets::class);
        $freshSheets->spreadsheets_values = $freshValuesResource;

        $service = new class($staleSheets, $freshSheets) extends GoogleSheetService {
            public function __construct(
                private Sheets $stale,
                private Sheets $fresh
            ) {}

            public function createUserOAuthService(User $user, bool $forceRefresh = false): Sheets
            {
                return $forceRefresh ? $this->fresh : $this->stale;
            }
        };

        $rows = $service->fetchSheetRows('sheet-123', 'Sheet1', 'A1:Z1', $user);

        $this->assertSame([['NIM', 'Nama', 'Prodi']], $rows);
    }
}
