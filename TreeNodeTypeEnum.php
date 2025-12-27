<?php


/**
 * 树节点类型枚举
 * Class TreeNodeTypeEnum
 * @package app\common\enum
 */
class TreeNodeTypeEnum
{
    /**
     * 节点类型
     */
    const REAL_USER = 1;    // 真实用户
    const ROBOT = 2;        // 机器人
    
    /**
     * @notes 获取类型描述
     * @param int $type
     * @return string
     * @author Tab
     * @date 2025/12/16
     */
    public static function getTypeDesc($type)
    {
        $desc = [
            self::REAL_USER => '真实用户',
            self::ROBOT => '机器人',
        ];
        return $desc[$type] ?? '未知';
    }
    
    /**
     * @notes 获取所有类型
     * @return array
     * @author Tab
     * @date 2025/12/16
     */
    public static function getAllTypes()
    {
        return [
            self::REAL_USER => '真实用户',
            self::ROBOT => '机器人',
        ];
    }
}
