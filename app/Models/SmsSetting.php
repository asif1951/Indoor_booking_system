<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsSetting extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['enabled', 'provider', 'method', 'url', 'api_key', 'sender_id', 'template'];

    protected $casts = ['enabled' => 'boolean', 'api_key' => 'encrypted'];

    public const DEFAULT_TEMPLATE = 'Dear {name}, {indoor} booking confirmed: {date}, {start}-{end}. Paid: Tk{paid}, Due: Tk{due}. Help: {phone}';

    public const PRESETS = [
        'bulksmsbd' => ['label' => 'BulkSMSBD', 'method' => 'GET',
            'url' => 'http://bulksmsbd.net/api/smsapi?api_key={api_key}&type=text&number={number}&senderid={sender}&message={message}'],
        'greenweb'  => ['label' => 'Green Web (BD)', 'method' => 'GET',
            'url' => 'https://api.greenweb.com.bd/api.php?token={api_key}&to={number}&message={message}'],
        'custom'    => ['label' => 'Custom URL', 'method' => 'GET', 'url' => ''],
    ];

    public static function current(): self
    {
        return static::first() ?? new static([
            'enabled' => false, 'provider' => 'bulksmsbd', 'method' => 'GET',
            'url' => self::PRESETS['bulksmsbd']['url'], 'template' => self::DEFAULT_TEMPLATE,
        ]);
    }
}
