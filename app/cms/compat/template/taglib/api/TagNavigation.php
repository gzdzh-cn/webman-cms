<?php
/**
 * Created by PhpStorm.
 * User: admin
 * Date: 2022/8/3
 * Time: 16:42
 */

namespace app\cms\compat\template\taglib\api;

final class TagNavigation extends Base
{
    public function getNavigation($position_id = null, $nav_id = null)
    {
        $options = [];
        $options += array_filter(compact('position_id','nav_id'), static fn($v) => $v !== '' && $v !== null);
        return (new PublicTags())->read('apiNavigation', $options + ['aid'=>$this->aid, 'typeid'=>$this->tid]);
    }
}
