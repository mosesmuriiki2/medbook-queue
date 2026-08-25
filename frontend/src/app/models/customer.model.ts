export type OriginalPriority = 'normal' | 'priority' | 'emergency';
export type CustomerStatus = 'waiting' | 'being_served' | 'completed' | 'cancelled';

export interface Customer {
  id: number;
  name: string;
  service_required: string;
  arrival_at: string;
  original_priority: OriginalPriority;
  status: CustomerStatus;
  // Only populated while status is 'waiting' - the API returns null
  // otherwise, since effective priority / waiting time are undefined
  // outside of the Waiting state (Rule 4 of the brief).
  effective_priority: OriginalPriority | null;
  waiting_minutes: number | null;
  queue_position?: number;
  created_at: string;
}

export interface NewCustomerPayload {
  name: string;
  service_required: string;
  original_priority: OriginalPriority;
  arrival_at?: string;
}
