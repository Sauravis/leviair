import { useAuth } from '@/features/auth/api';

import { useAssignees, type Ticket } from '../api';

/**
 * Si la persona puede asignarse el ticket: lo clasifica, no es ya la responsable y
 * está entre los posibles responsables del grupo. La API vuelve a comprobarlo al guardar.
 */
export function useSelfAssign(ticket: Ticket): { canSelfAssign: boolean; userId: number | null } {
  const { user } = useAuth();
  const assignees = useAssignees(ticket.group?.id ?? null, ticket.allowed.classify);
  const canSelfAssign =
    ticket.allowed.classify && user !== null && ticket.assignee?.id !== user.id && (assignees.data ?? []).some((person) => person.id === user.id);

  return { canSelfAssign, userId: user?.id ?? null };
}
