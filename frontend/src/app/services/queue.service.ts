import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { map } from 'rxjs/operators';
import { environment } from '../../environments/environment';
import { Customer, CustomerStatus, NewCustomerPayload } from '../models/customer.model';

interface ApiListResponse<T> {
  data: T[];
}

interface ApiItemResponse<T> {
  data: T;
}

@Injectable({ providedIn: 'root' })
export class QueueService {
  private readonly baseUrl = environment.apiBaseUrl;

  constructor(private readonly http: HttpClient) {}

  /** All customers, any status - for the "all customers" view. */
  listCustomers(): Observable<Customer[]> {
    return this.http
      .get<ApiListResponse<Customer>>(`${this.baseUrl}/customers`)
      .pipe(map((res) => res.data));
  }

  /** The calculated, ordered queue of Waiting customers only. */
  getQueue(): Observable<Customer[]> {
    return this.http
      .get<ApiListResponse<Customer>>(`${this.baseUrl}/queue`)
      .pipe(map((res) => res.data));
  }

  addCustomer(payload: NewCustomerPayload): Observable<Customer> {
    return this.http
      .post<ApiItemResponse<Customer>>(`${this.baseUrl}/customers`, payload)
      .pipe(map((res) => res.data));
  }

  updateStatus(customerId: number, status: CustomerStatus): Observable<Customer> {
    return this.http
      .patch<ApiItemResponse<Customer>>(`${this.baseUrl}/customers/${customerId}/status`, { status })
      .pipe(map((res) => res.data));
  }
}
