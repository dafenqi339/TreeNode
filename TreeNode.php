<?php


use app\common\enum\TreeNodeStatusEnum;
use app\common\enum\TreeNodeTypeEnum;
use think\model\concern\SoftDelete;

/**
 * 3叉树节点模型
 * Class TreeNode
 * @package app\common\model
 */
class TreeNode extends BaseModel
{
    use SoftDelete;
    
    protected $deleteTime = 'delete_time';
    
    /**
     * @notes 关联用户
     * @return \think\model\relation\HasOne
     * @author Tab
     * @date 2025/12/16
     */
    public function user()
    {
        return $this->hasOne(User::class, 'id', 'user_id')
            ->field('id,sn,nickname,avatar,level,mobile');
    }
    
    /**
     * @notes 关联父节点
     * @return \think\model\relation\HasOne
     * @author Tab
     * @date 2025/12/16
     */
    public function parentNode()
    {
        return $this->hasOne(TreeNode::class, 'id', 'parent_node_id');
    }
    
    /**
     * @notes 关联子节点
     * @return \think\model\relation\HasMany
     * @author Tab
     * @date 2025/12/16
     */
    public function childrenNodes()
    {
        return $this->hasMany(TreeNode::class, 'parent_node_id', 'id')
            ->where('status', TreeNodeStatusEnum::CONFIRMED)
            ->order('position_index', 'asc');
    }
    
    /**
     * @notes 关联实际推广人
     * @return \think\model\relation\HasOne
     * @author Tab
     * @date 2025/12/16
     */
    public function realPromoter()
    {
        return $this->hasOne(User::class, 'id', 'real_promoter_id')
            ->field('id,sn,nickname,avatar,level');
    }
    
    /**
     * @notes 状态描述获取器
     * @param $value
     * @param $data
     * @return string
     * @author Tab
     * @date 2025/12/16
     */
    public function getStatusDescAttr($value, $data)
    {
        return TreeNodeStatusEnum::getStatusDesc($data['status'] ?? 0);
    }
    
    /**
     * @notes 类型描述获取器
     * @param $value
     * @param $data
     * @return string
     * @author Tab
     * @date 2025/12/16
     */
    public function getNodeTypeDescAttr($value, $data)
    {
        return TreeNodeTypeEnum::getTypeDesc($data['node_type'] ?? 1);
    }
    
    /**
     * @notes 创建时间获取器
     * @param $value
     * @return false|string
     * @author Tab
     * @date 2025/12/16
     */
    public function getCreateTimeAttr($value)
    {
        return $value ? date('Y-m-d H:i:s', $value) : '';
    }
    
    /**
     * @notes 确认时间获取器
     * @param $value
     * @return false|string
     * @author Tab
     * @date 2025/12/16
     */
    public function getConfirmTimeAttr($value)
    {
        return $value ? date('Y-m-d H:i:s', $value) : '';
    }
}
