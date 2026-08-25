import { Component, OnDestroy, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Subscription, interval, startWith, switchMap } from 'rxjs';
import { QueueService } from './services/queue.service';
import { Customer, CustomerStatus, NewCustomerPayload, OriginalPriority } from './models/customer.model';

const PRIORITY_LABEL: Record<OriginalPriority, string> = {
  emergency: 'Emergency',
  priority: 'Priority',
  normal: 'Normal',
};

const STATUS_LABEL: Record<CustomerStatus, string> = {
  waiting: 'Waiting',
  being_served: 'Being Served',
  completed: 'Completed',
  cancelled: 'Cancelled',
};

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './app.component.html',
  styleUrl: './app.component.css',
})
export class AppComponent implements OnInit, OnDestroy {
  queue: Customer[] = [];
  allCustomers: Customer[] = [];
  showAllCustomers = false;

  errorMessage: string | null = null;
  infoMessage: string | null = null;

  submitting = false;

  newCustomer: NewCustomerPayload = {
    name: '',
    service_required: '',
    original_priority: 'normal',
  };

  readonly priorityLabel = PRIORITY_LABEL;
  readonly statusLabel = STATUS_LABEL;

  private pollSubscription?: Subscription;

  constructor(private readonly queueService: QueueService) {}

  ngOnInit(): void {
    // Poll every 15s so waiting-time escalation is reflected without the
    // user needing to refresh manually - the server is always the source
    // of truth for the calculation, this is purely for a live-feeling UI.
    this.pollSubscription = interval(15000)
      .pipe(
        startWith(0),
        switchMap(() => this.queueService.getQueue())
      )
      .subscribe({
        next: (queue) => (this.queue = queue),
        error: () => (this.errorMessage = 'Could not reach the API. Is the Laravel server running?'),
      });
  }

  ngOnDestroy(): void {
    this.pollSubscription?.unsubscribe();
  }

  refreshQueue(): void {
    this.queueService.getQueue().subscribe({
      next: (queue) => (this.queue = queue),
      error: () => (this.errorMessage = 'Could not refresh the queue.'),
    });
  }

  toggleAllCustomers(): void {
    this.showAllCustomers = !this.showAllCustomers;
    if (this.showAllCustomers) {
      this.queueService.listCustomers().subscribe({
        next: (customers) => (this.allCustomers = customers),
        error: () => (this.errorMessage = 'Could not load all customers.'),
      });
    }
  }

  addCustomer(): void {
    this.errorMessage = null;
    this.infoMessage = null;

    if (!this.newCustomer.name.trim() || !this.newCustomer.service_required.trim()) {
      this.errorMessage = 'Name and service required are both mandatory.';
      return;
    }

    this.submitting = true;
    this.queueService.addCustomer(this.newCustomer).subscribe({
      next: (customer) => {
        this.submitting = false;
        this.infoMessage = `${customer.name} added to the queue.`;
        this.newCustomer = { name: '', service_required: '', original_priority: 'normal' };
        this.refreshQueue();
        if (this.showAllCustomers) {
          this.toggleAllCustomers();
          this.toggleAllCustomers();
        }
      },
      error: (err) => {
        this.submitting = false;
        this.errorMessage = this.extractError(err);
      },
    });
  }

  changeStatus(customer: Customer, status: CustomerStatus): void {
    this.errorMessage = null;
    this.infoMessage = null;

    this.queueService.updateStatus(customer.id, status).subscribe({
      next: () => {
        this.infoMessage = `${customer.name} is now ${STATUS_LABEL[status]}.`;
        this.refreshQueue();
        if (this.showAllCustomers) {
          this.queueService.listCustomers().subscribe((customers) => (this.allCustomers = customers));
        }
      },
      error: (err) => {
        this.errorMessage = this.extractError(err);
      },
    });
  }

  private extractError(err: any): string {
    if (err?.error?.errors) {
      return Object.values(err.error.errors as Record<string, string[]>)
        .flat()
        .join(' ');
    }
    return err?.error?.message ?? 'Something went wrong. Please try again.';
  }
}
