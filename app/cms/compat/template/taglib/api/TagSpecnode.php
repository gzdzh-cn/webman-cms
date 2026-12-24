<?php
/**
 * Created by PhpStorm.
 * User: admin
 * Date: 2022/7/22
 * Time: 14:45
 */

namespace app\cms\compat\template\taglib\api;

final class TagSpecnode extends Base
{
    public function getSpecnode($aid = 0,$title = '', $code = '',$thumb = '',$is_list = 0,$addfields = '')
    {
        $options = [];
        $options += array_filter(compact('aid','title','code','thumb','is_list','addfields'), static fn($v) => $v !== '' && $v !== null);
        return (new PublicTags())->read('apiSpecnode', $options + ['aid'=>$this->aid, 'typeid'=>$this->tid]);
    }
}
