import { DOCUMENT } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { finalize } from 'rxjs';

import { AuthService } from '../auth.service';
import { API_BASE } from '../api.config';
import { ProgramList } from '../program-list/program-list';
import { AddProgram } from '../add-program/add-program';

@Component({
  selector: 'app-dashboard',
  imports: [ProgramList, AddProgram],
  templateUrl: './dashboard.html',
  styleUrl: './dashboard.css'
})
export class Dashboard {
  private readonly document = inject(DOCUMENT);
  private readonly returnTarget = new URL(this.document.baseURI).pathname === '/'
    ? 'angular-dev' : 'angular';
  readonly accountEmailUrl = `${API_BASE}/account_email.php?return_to=${this.returnTarget}`;
  readonly recycleBinUrl = `${API_BASE}/recycle_bin.php?return_to=${this.returnTarget}`;
  readonly loggingOut = signal(false);
  readonly logoutError = signal('');

  constructor(
    public auth: AuthService,
    private router: Router
  ) {}

  logout(): void {
    if (this.loggingOut()) {
      return;
    }

    this.loggingOut.set(true);
    this.logoutError.set('');

    this.auth.logout()
      .pipe(
        finalize(() => this.loggingOut.set(false))
      )
      .subscribe({
        next: (response) => {
          if (response.success) {
            void this.router.navigate(['/login']);
          } else {
            this.logoutError.set('Logout failed. Please try again.');
          }
        },
        error: () => {
          this.logoutError.set(
            'Could not complete logout. Please try again.'
          );
        }
      });
  }
}
