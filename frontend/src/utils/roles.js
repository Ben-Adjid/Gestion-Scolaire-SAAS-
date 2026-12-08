// Le super administrateur (plateforme à établissement unique) a les accès de tous les rôles de l'école.
// À utiliser pour toute vérification « ce compte peut-il faire / voir cela ? ».
export function aLeRole(role, roles = []) {
  return role === 'super_admin' || roles.includes(role)
}
