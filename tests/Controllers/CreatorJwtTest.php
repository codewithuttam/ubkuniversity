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

        $this->assertSame(99, $accessDecoded['user_id']);
        $this->assertSame('access', $accessDecoded['type']);
    }

    public function testRefreshTokenIsNotAcceptedAsAccessToken(): void
    {
        $jwt = new CreatorJwt();
        $bundle = $jwt->GenerateToken(['role' => 'student', 'ID' => 5, 'schema_name' => 't'], true);

        $this->expectException(UnexpectedValueException::class);
        $jwt->DecodeToken($bundle['refresh_token']);
    }

    /**
     * @dataProvider audienceProvider
     */
    public function testEachLoginRoleGetsItsAudience(array $claims, string $expected): void
    {
        $jwt = new CreatorJwt();
        $decoded = $jwt->DecodeToken($jwt->GenerateToken($claims + ['schema_name' => 't'], true)['access_token']);

        $this->assertSame($expected, $jwt->audienceOf($decoded));
        if ($expected !== CreatorJwt::AUD_NONE) {
            $this->assertSame($expected, $decoded['aud']);
        }
    }

    public static function audienceProvider(): array
    {
        return [
            'branch admin' => [['role' => 'school', 'ID' => 7], CreatorJwt::AUD_ADMIN],
            'web staff' => [['role' => 'staff', 'ID' => 8], CreatorJwt::AUD_STAFF],
            'staff app numeric role' => [['role' => '4', 'ID' => 8], CreatorJwt::AUD_STAFF],
            'principal' => [['role' => 'principal', 'ID' => 8], CreatorJwt::AUD_STAFF],
            'student / parent' => [['role' => 'student', 'ID' => 21], CreatorJwt::AUD_STUDENT],
            'marketing' => [['role' => '5', 'role_type' => 'marketing_person'], CreatorJwt::AUD_MARKETING],
            'superadmin' => [['role' => 'superadmin'], CreatorJwt::AUD_SUPERADMIN],
            'unknown role' => [['role' => 'hacker'], CreatorJwt::AUD_NONE],
            'no role' => [['user_id' => 1], CreatorJwt::AUD_NONE],
        ];
    }

    public function testChangingRoleOrAudienceWithoutResigningIsRejected(): void
    {
        require_once dirname(__DIR__) . '/Support/SecurityTestKit.php';
        $jwt = new CreatorJwt();
        $student = SecurityTestKit::accessToken('student');

        foreach ([['role' => 'school'], ['aud' => 'admin'], ['aud' => 'admin', 'role' => 'school'], ['branchID' => 999], ['schema_name' => 'other_tenant']] as $change) {
            try {
                $jwt->DecodeToken(SecurityTestKit::tamperPayload($student, $change));
                $this->fail('Tampered token accepted: ' . json_encode($change));
            } catch (UnexpectedValueException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testStudentTokenCannotBeVerifiedAsAnotherAudience(): void
    {
        $jwt = new CreatorJwt();
        $student = $jwt->GenerateToken(['role' => 'student', 'ID' => 21, 'schema_name' => 't']);
        // Re-labelling the token as admin selects the admin key, so the
        // student-key signature no longer matches.
        [$h, $p, $s] = explode('.', $student);
        $claims = json_decode(JWT::urlsafeB64Decode($p), true);
        $claims['aud'] = 'admin';
        $forged = $h . '.' . JWT::urlsafeB64Encode(json_encode($claims)) . '.' . $s;

        $this->expectException(UnexpectedValueException::class);
        $jwt->DecodeToken($forged);
    }

    public function testUnknownAudienceIsRejected(): void
    {
        $jwt = new CreatorJwt();
        $token = JWT::encode(['aud' => 'root', 'role' => 'school', 'type' => 'access'], 'unit-test-secret', 'HS256');

        $this->expectException(UnexpectedValueException::class);
        $jwt->DecodeToken($token);
    }

    public function testUnsignedAndAlgorithmSwappedTokensAreRejected(): void
    {
        $jwt = new CreatorJwt();
        $payload = JWT::urlsafeB64Encode(json_encode(['role' => 'school', 'ID' => 7, 'type' => 'access']));
        $none = JWT::urlsafeB64Encode(json_encode(['alg' => 'none', 'typ' => 'JWT'])) . '.' . $payload . '.';
        $hs512 = JWT::encode(['role' => 'school', 'ID' => 7, 'type' => 'access'], 'unit-test-secret', 'HS512');

        foreach ([$none, $hs512] as $token) {
            try {
                $jwt->DecodeToken($token);
                $this->fail('Token with substituted algorithm accepted');
            } catch (Throwable $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testExpiredTokenIsRejected(): void
    {
        $jwt = new CreatorJwt();
        $token = $jwt->GenerateToken(['role' => 'school', 'ID' => 7, 'schema_name' => 't', 'iat' => time() - 7200, 'nbf' => time() - 7200, 'exp' => time() - 3600]);

        $this->expectException(ExpiredException::class);
        $jwt->DecodeToken($token);
    }

    public function testWrongSecretIsRejected(): void
    {
        $jwt = new CreatorJwt();
        $foreign = JWT::encode(['role' => 'school', 'ID' => 7, 'type' => 'access'], 'some-other-secret', 'HS256');

        $this->expectException(SignatureInvalidException::class);
        $jwt->DecodeToken($foreign);
    }

    public function testLegacyTokensAreAcceptedOnlyDuringMigrationWindow(): void
    {
        $legacy = JWT::encode(['role' => 'school', 'ID' => 7, 'type' => 'access', 'schema_name' => 't'], 'unit-test-secret', 'HS256');

        $jwt = new CreatorJwt();
        $decoded = $jwt->DecodeToken($legacy);
        $this->assertSame(CreatorJwt::AUD_ADMIN, $jwt->audienceOf($decoded));

        $jwt->setAcceptLegacyTokens(false);
        $this->expectException(UnexpectedValueException::class);
        $jwt->DecodeToken($legacy);
    }

    public function testRefreshedAccessTokenKeepsAudienceAndExpires(): void
    {
        $jwt = new CreatorJwt();
        $bundle = $jwt->GenerateToken(['role' => 'student', 'ID' => 21, 'schema_name' => 't'], true);

        $result = $jwt->RefreshToken($bundle['refresh_token']);
        $decoded = $jwt->DecodeToken($result['access_token']);

        $this->assertSame('student', $decoded['aud']);
        $this->assertArrayHasKey('exp', $decoded);
        $this->assertGreaterThan(time(), $decoded['exp']);
    }

    public function testFeeItemTokensAreSeparateFromAccessTokens(): void
    {
        $jwt = new CreatorJwt();
        $fee = $jwt->GenerateFeeItemToken(['fees_name' => 'Tuition', 'due_amount' => 1500]);

        $this->assertSame(1500, $jwt->DecodeFeeItemToken($fee)['due_amount']);

        try {
            $jwt->DecodeToken($fee);
            $this->fail('Fee item token accepted as an access token');
        } catch (Throwable $e) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(UnexpectedValueException::class);
        $jwt->DecodeFeeItemToken($jwt->GenerateToken(['role' => 'student', 'ID' => 21, 'schema_name' => 't']));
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

