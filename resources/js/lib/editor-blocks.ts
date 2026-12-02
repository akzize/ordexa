type Json = Record<string, unknown>;

const isObject = (value: unknown): value is Json =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/** PHP encodes an empty map as `[]`; BlockNote expects `{}` for props and styles. */
const asMap = (value: unknown): Json => (isObject(value) ? value : {});

function inline(nodes: unknown): unknown {
    if (!Array.isArray(nodes)) {
        return nodes;
    }

    return nodes.map((node) => {
        if (!isObject(node)) {
            return node;
        }

        return node.type === 'link'
            ? { ...node, content: inline(node.content) }
            : { ...node, styles: asMap(node.styles) };
    });
}

/**
 * Stored blocks (as the server returns them) in the shape BlockNote expects:
 * empty `props` and `styles` become objects, recursively through children.
 */
export function toEditorBlocks(blocks: unknown[]): unknown[] {
    return blocks.map((block) => {
        if (!isObject(block)) {
            return block;
        }

        return {
            ...block,
            props: asMap(block.props),
            ...(block.content !== undefined && {
                content: inline(block.content),
            }),
            children: toEditorBlocks(
                Array.isArray(block.children) ? block.children : [],
            ),
        };
    });
}
