<?php
namespace App\AnalyticsPro\Models;
use Illuminate\Database\Eloquent\Model;
final class Credential extends Model
{
    protected $table = 'analytics_pro_credentials';
    protected $fillable = ['channel_code','provider','secret'];
    protected $hidden = ['secret'];
    protected $casts = ['secret'=>'encrypted'];
}
