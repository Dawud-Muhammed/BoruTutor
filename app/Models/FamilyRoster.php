<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $guardian_id
 * @property int $payer_id
 * @property int $customer_id
 * @property int $version
 * @property string $format
 * @property string $language
 * @property string $fingerprint
 */
#[Hidden(['guardian_id', 'payer_id', 'customer_id', 'fingerprint'])]
final class FamilyRoster extends Model {}
