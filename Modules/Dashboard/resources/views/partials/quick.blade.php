{{-- Each shortcut is shown only to someone allowed to open its page; a teacher used to see
     four buttons that all ended in a 403. The permission names are the ones the target
     controllers' middleware enforces. --}}
@canany(['students.create', 'fees.view', 'communication.notices', 'front_office.create'])
<div class="quick">
  @can('students.create')
  <a class="qbtn" href="{{ route('academic.students.create') }}"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i> New Admission</a>
  @endcan
  @can('fees.view')
  <a class="qbtn" href="{{ route('fees.collect.index') }}"><i class="fa-solid fa-sack-dollar" aria-hidden="true"></i> Collect Fee</a>
  @endcan
  @can('communication.notices')
  <a class="qbtn" href="{{ route('communication.notices.create') }}"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> Add Notice</a>
  @endcan
  @can('front_office.create')
  <a class="qbtn" href="{{ route('frontoffice.enquiries.create') }}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> New Enquiry</a>
  @endcan
</div>
@endcanany
