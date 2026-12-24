export function descendantIds(folderId, childrenByParent) {
    const ids = new Set([folderId]);
    const stack = [folderId];

    while (stack.length > 0) {
        for (const child of childrenByParent.get(stack.pop()) ?? []) {
            ids.add(child.id);
            stack.push(child.id);
        }
    }

    return ids;
}

/**
 * Pohon folder penugasan: anak per induk, jalur lengkap tiap folder, dan urutan tampil (induk lalu anak) dengan kedalaman.
 */
export function folderTree(folders) {
    const byId = new Map(folders.map((folder) => [folder.id, folder]));
    const childrenByParent = new Map();

    for (const folder of folders) {
        // Folder yang induknya tidak terlihat oleh pengguna tidak dikirim server, jadi tidak ada yatim.
        const parentKey = folder.parent_id !== null && byId.has(folder.parent_id) ? folder.parent_id : null;
        childrenByParent.set(parentKey, [...(childrenByParent.get(parentKey) ?? []), folder]);
    }

    const pathOf = (folder) => {
        const names = [];

        for (let current = folder; current; current = byId.get(current.parent_id)) {
            names.unshift(current.name);
        }

        return names.join(' / ');
    };

    const ordered = [];
    const visit = (parentKey, depth) => {
        for (const folder of childrenByParent.get(parentKey) ?? []) {
            ordered.push({ folder: { ...folder, path: pathOf(folder) }, depth });
            visit(folder.id, depth + 1);
        }
    };
    visit(null, 0);

    return { childrenByParent, ordered };
}
