<?php
declare(strict_types=1);
namespace CMUD;

final class ChannelConfig
{
    private const MESSAGE_KEYS = [
        'welcome','ask_name','ask_student_id','ask_phone','confirmation','submitted',
        'approved','rejected','invalid_name','invalid_student_id','invalid_phone','resume',
    ];
    private const PLACEHOLDERS = ['channel_name','student_name','student_id','phone_number'];

    public static function defaults(string $name = 'Admissions'): array
    {
        return [
            'schema_version'=>1, 'name'=>$name, 'description'=>'', 'invitation_link'=>'',
            'admin_ids'=>[], 'phone_mode'=>'required',
            'messages'=>[
                'welcome'=>'Welcome to {channel_name}.','ask_name'=>'Please enter your full name.',
                'ask_student_id'=>'Please enter your Student ID.','ask_phone'=>'Please enter your phone number.',
                'confirmation'=>"Please review your information for {channel_name}.",
                'submitted'=>'Your request has been submitted for approval.','approved'=>'Your request has been approved.',
                'rejected'=>'Your request has been declined.','invalid_name'=>'Please enter a valid full name.',
                'invalid_student_id'=>'Please enter a valid Student ID.','invalid_phone'=>'Please enter a valid phone number.',
                'resume'=>'Please continue your application.',
            ],
        ];
    }

    public static function decode(string $json): array
    {
        $shape = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$shape instanceof \stdClass) throw new \InvalidArgumentException('Channel config must be an object.');
        $cfg = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $cfg = array_replace(self::defaults(), $cfg);
        if (($cfg['schema_version'] ?? null) !== 1) throw new \InvalidArgumentException('Unsupported channel config version.');
        foreach (['name','description','invitation_link'] as $key) {
            if (!is_string($cfg[$key]) || strlen($cfg[$key]) > ($key === 'description' ? 2000 : 250)) throw new \InvalidArgumentException('Invalid channel '.$key.'.');
            $cfg[$key] = trim($cfg[$key]);
        }
        if ($cfg['name'] === '') throw new \InvalidArgumentException('Channel name is required.');
        if ($cfg['invitation_link'] !== '' && (!filter_var($cfg['invitation_link'], FILTER_VALIDATE_URL) || strtolower((string)parse_url($cfg['invitation_link'], PHP_URL_SCHEME)) !== 'https' || !in_array(strtolower((string)parse_url($cfg['invitation_link'], PHP_URL_HOST)), ['t.me','www.t.me','telegram.me','www.telegram.me'], true))) throw new \InvalidArgumentException('Invitation link must be a complete HTTPS Telegram URL.');
        if (!is_array($cfg['admin_ids']) || !array_is_list($cfg['admin_ids'])) throw new \InvalidArgumentException('Channel administrator IDs must be a list.');
        $ids=[];
        foreach ($cfg['admin_ids'] as $admin) {
            if (!is_string($admin) && !is_int($admin)) throw new \InvalidArgumentException('Invalid channel administrator ID.');
            $admin=(string)$admin;
            if (!preg_match('/^[1-9][0-9]{0,19}$/', $admin)) throw new \InvalidArgumentException('Invalid channel administrator ID.');
            $ids[]=$admin;
        }
        $cfg['admin_ids']=array_values(array_unique($ids));
        if (!in_array($cfg['phone_mode'], ['disabled','optional','required'], true)) throw new \InvalidArgumentException('Invalid phone mode.');
        if (!is_array($cfg['messages'])) throw new \InvalidArgumentException('Messages must be an object.');
        $messages=array_replace(self::defaults()['messages'], $cfg['messages']);
        foreach ($messages as $key=>$message) {
            if (!in_array($key, self::MESSAGE_KEYS, true) || !is_string($message) || strlen($message)>4000) throw new \InvalidArgumentException('Invalid channel message.');
            preg_match_all('/\{([^{}]+)\}/', $message, $matches);
            foreach ($matches[1] as $placeholder) if (!in_array($placeholder, self::PLACEHOLDERS, true)) throw new \InvalidArgumentException('Unsupported message placeholder.');
        }
        $cfg['messages']=$messages;
        return $cfg;
    }
}
