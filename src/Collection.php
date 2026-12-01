<?php

namespace Kalnoy\Nestedset;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as BaseCollection;
use Kalnoy\Nestedset\Contracts\NestedSetCollection;
use Kalnoy\Nestedset\Exceptions\NestedSetException;

/**
 * @template Tmodel of Model
 *
 * @phpstan-type NodeModel \Kalnoy\Nestedset\Contracts\Node<Tmodel>&Model
 *
 * @extends EloquentCollection<array-key,NodeModel>
 *
 * @implements NestedSetCollection<Tmodel>
 */
final class Collection extends EloquentCollection implements NestedSetCollection
{
	/**
	 * Fill `parent` and `children` relationships for every node in the collection.
	 *
	 * This will overwrite any previously set relations.
	 *
	 * @return $this
	 */
	public function linkNodes()
	{
		if ($this->isEmpty()) {
			return $this;
		}

		/** @var NodeModel */
		$first = $this->first();
		$groupedNodes = $this->toBase()->groupBy($first->getParentIdName());

		/** @var NodeModel $node */
		foreach ($this->items as $node) {
			if ($node->getParentId() === null) {
				/** @disregard */
				$node->setRelation('parent', null);
			}

			$children = $groupedNodes->get($node->getKey(), []);

			if (count($children) > 0) {
				foreach ($children as $child) {
					/** @disregard */
					$child->setRelation('parent', $node);
				}
			}

			/** @disregard */
			$node->setRelation('children', EloquentCollection::make($children));
		}

		return $this;
	}

	/**
	 * Build a tree from a list of nodes. Each item will have set children relation.
	 *
	 * To successfully build tree "id", "_lft" and "parent_id" keys must present.
	 *
	 * If `$root` is provided, the tree will contain only descendants of that node.
	 *
	 * @param mixed $root
	 *
	 * @return NestedSetCollection<Tmodel>
	 */
	public function toTree($root = false): NestedSetCollection
	{
		if ($this->isEmpty()) {
			return new static();
		}

		$this->linkNodes();

		$items = [];

		$root = $this->getRootNodeId($root);

		/** @var NodeModel $node */
		foreach ($this->items as $node) {
			if ($node->getParentId() === $root) {
				$items[] = $node;
			}
		}

		return new static($items);
	}

	/**
	 * @param mixed $root
	 *
	 * @return array-key
	 */
	protected function getRootNodeId($root = false)
	{
		if (NestedSet::isNode($root)) {
			return $root->getKey();
		}

		if ($root !== false) {
			return $root;
		}

		// If root node is not specified we take parent id of node with
		// least lft value as root node id.
		$leastValue = null;

		/** @var NodeModel $node */
		foreach ($this->items as $node) {
			if ($leastValue === null || $node->getLft() < $leastValue) {
				$leastValue = $node->getLft();
				$root = $node->getParentId();
			}
		}

		if ($root === null || $root === false) {
			throw new NestedSetException('root is null or false.');
		}

		return $root;
	}

	/**
	 * Build a list of nodes that retain the order that they were pulled from
	 * the database.
	 *
	 * @param bool $root
	 *
	 * @return NestedSetCollection<Tmodel>
	 */
	public function toFlatTree($root = false): NestedSetCollection
	{
		if ($this->isEmpty()) {
			return new static();
		}

		/** @var NodeModel */
		$first = $this->first();
		$groupedNodes = $this->toBase()->groupBy($first->getParentIdName());

		$flat = [];
		self::flattenTree($groupedNodes, $this->getRootNodeId($root), $flat);

		return new static($flat);
	}

	/**
	 * Flatten a tree into a non recursive list, depth first.
	 *
	 * @param BaseCollection<array-key,BaseCollection<int,NodeModel>> $groupedNodes
	 * @param array-key                                               $parentId
	 * @param list<NodeModel>                                         $flat
	 */
	private static function flattenTree(BaseCollection $groupedNodes, $parentId, array &$flat): void
	{
		foreach ($groupedNodes->get($parentId, []) as $node) {
			$flat[] = $node;

			self::flattenTree($groupedNodes, $node->getKey(), $flat);
		}
	}
}
