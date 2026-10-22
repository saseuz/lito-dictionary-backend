<?php

namespace Tests\Support;

use CBOR\ByteStringObject as Bytes;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject as NInt;
use CBOR\TextStringObject as Text;
use CBOR\UnsignedIntegerObject as UInt;
use ParagonIE\ConstantTime\Base64UrlSafe as Base64;

// Ephemeral software authenticator for exercising the real WebAuthn library.
// No production credential or pre-generated private key is used.
class VirtualPasskey
{
    public \OpenSSLAsymmetricKey $key;

    public string $id;

    public string $handle = '';

    public function __construct()
    {
        $options = ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        if (is_file('/etc/ssl/openssl.cnf')) {
            $options['config'] = '/etc/ssl/openssl.cnf';
        }
        $key = openssl_pkey_new($options);
        if ($key === false) {
            throw new \RuntimeException('Cannot generate the test authenticator key.');
        }
        $this->key = $key;
        $this->id = random_bytes(32);
    }

    public function register(array $options, string $origin = 'http://localhost:3000'): array
    {
        $this->handle = $options['user']['id'];
        $rsa = openssl_pkey_get_details($this->key)['rsa'];
        $cose = MapObject::create()->add(UInt::create(1), UInt::create(3))
            ->add(UInt::create(3), NInt::create(-257))
            ->add(NInt::create(-1), Bytes::create($rsa['n']))
            ->add(NInt::create(-2), Bytes::create($rsa['e']));
        $authData = hash('sha256', $options['rp']['id'], true).chr(0x45).pack('N', 0).str_repeat("\0", 16).pack('n', strlen($this->id)).$this->id.(string) $cose;
        $attestation = MapObject::create()->add(Text::create('fmt'), Text::create('none'))
            ->add(Text::create('attStmt'), MapObject::create())
            ->add(Text::create('authData'), Bytes::create($authData));

        return $this->credential(['clientDataJSON' => $this->clientData('webauthn.create', $options['challenge'], $origin), 'attestationObject' => Base64::encodeUnpadded((string) $attestation), 'transports' => ['internal']]);
    }

    public function assert(array $options, int $counter = 1, string $origin = 'http://localhost:3000', bool $verified = true): array
    {
        $client = $this->clientData('webauthn.get', $options['challenge'], $origin);
        $authData = hash('sha256', $options['rpId'], true).chr($verified ? 0x05 : 0x01).pack('N', $counter);
        openssl_sign($authData.hash('sha256', Base64::decodeNoPadding($client), true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return $this->credential(['clientDataJSON' => $client, 'authenticatorData' => Base64::encodeUnpadded($authData), 'signature' => Base64::encodeUnpadded($signature), 'userHandle' => $this->handle]);
    }

    private function clientData(string $type, string $challenge, string $origin): string
    {
        return Base64::encodeUnpadded(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false], JSON_THROW_ON_ERROR));
    }

    private function credential(array $response): array
    {
        return ['id' => Base64::encodeUnpadded($this->id), 'rawId' => Base64::encodeUnpadded($this->id), 'type' => 'public-key', 'response' => $response];
    }
}
