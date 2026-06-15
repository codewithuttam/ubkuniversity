<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CreatorJwtTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        putenv('JWT_KEY=unit-test-secret');
        $_ENV['JWT_KEY'] = 'unit-test-secret';
        $_SERVER['JWT_KEY'] = 'unit-test-secret';

        if (!class_exists(CreatorJwt::class, false)) {
            require APPPATH . 'libraries/CreatorJwt.php';
        }
    }

    public function testExtractTokenStripsBearerPrefix(): void
    {
        $jwt = new CreatorJwt();
        $this->assertSame('abc.def.ghi', $jwt->extractToken('Bearer abc.def.ghi'));
    }

    public function testExtractTokenKeepsRawToken(): void
    {
        $jwt = new CreatorJwt();
        $this->assertSame('abc.def.ghi', $jwt->extractToken('abc.def.ghi'));
    }

    public function testExtractTokenRejectsEmptyToken(): void
    {
        $jwt = new CreatorJwt();

        $this->expectException(UnexpectedValueException::class);
        $jwt->extractToken('   ');
    }

    public function testGenerateTokenReturnsJwtStringByDefault(): void
    {
        $jwt = new CreatorJwt();

        $token = $jwt->GenerateToken(['user_id' => 10]);
        $this->assertIsString($token);
        $this->assertCount(3, explode('.', $token));

        $decoded = $jwt->DecodeToken($token);
        $this->assertSame(10, $decoded['user_id']);
        $this->assertSame('access', $decoded['type']);
    }

    public function testGenerateTokenCanReturnRefreshTokenBundle(): void
    {
        $jwt = new CreatorJwt();

        $bundle = $jwt->GenerateToken(['user_id' => 99], true);
        $this->assertIsArray($bundle);
        $this->assertArrayHasKey('access_token', $bundle);
        $this->assertArrayHasKey('refresh_token', $bundle);
        $this->assertArrayHasKey('expires_in', $bundle);

        $accessDecoded = $jwt->DecodeToken($bundle['access_token']);
        $refreshDecoded = $jwt->DecodeToken($bundle['refresh_token']);

        $this->assertSame(99, $accessDecoded['user_id']);
        $this->assertSame(99, $refreshDecoded['user_id']);
        $this->assertSame('access', $accessDecoded['type']);
        $this->assertSame('refresh', $refreshDecoded['type']);
    }

    public function testRefreshTokenRejectsAccessToken(): void
    {
        $jwt = new CreatorJwt();
        $accessToken = $jwt->GenerateToken(['user_id' => 1]);

        $result = $jwt->RefreshToken($accessToken);
        $this->assertFalse($result['status']);
    }

    public function testRefreshTokenReturnsNewAccessTokenForValidRefreshToken(): void
    {
        $jwt = new CreatorJwt();
        $bundle = $jwt->GenerateToken(['user_id' => 2], true);

        $result = $jwt->RefreshToken($bundle['refresh_token']);
        $this->assertTrue($result['status']);
        $this->assertArrayHasKey('access_token', $result);

        $decoded = $jwt->DecodeToken($result['access_token']);
        $this->assertSame(2, $decoded['user_id']);
        $this->assertSame('access', $decoded['type']);
    }
}

