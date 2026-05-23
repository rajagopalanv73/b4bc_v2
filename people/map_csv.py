import csv
import os

input_file = r's:\xampp\htdocs\b4bcCardViewer\people\website_user_24.03.26.csv'
output_file = r's:\xampp\htdocs\b4bcCardViewer\people\website_user_mapped.csv'

out_headers = [
    'member_registered_id',
    'member_name',
    'member_address1',
    'member_address2',
    'member_address3',
    'member_city',
    'member_state',
    'member_country',
    'member_company_address',
    'company',
    'business_area',
    'service_provided',
    'phone_number',
    'email_address',
    'photo_url',
    'company_logo',
    'member_status',
    'member_zone'
]

with open(input_file, mode='r', encoding='utf-8', errors='replace') as infile, \
     open(output_file, mode='w', encoding='utf-8', newline='') as outfile:
    
    reader = csv.DictReader(infile)
    writer = csv.DictWriter(outfile, fieldnames=out_headers)
    
    writer.writeheader()
    for row in reader:
        out_row = {col: '' for col in out_headers}
        
        # Mappings
        out_row['member_name'] = row.get('first_name', '').strip()
        out_row['member_city'] = row.get('business_location', '').strip()
        out_row['company'] = row.get('company_name', '').strip()
        # Combining sector and Industry for business area might be better, or just use Industry
        out_row['business_area'] = row.get('Industry', '').strip()
        out_row['service_provided'] = row.get('business_nature', '').strip()
        out_row['phone_number'] = row.get('mobile_number', '').strip()
        out_row['email_address'] = row.get('display_name', '').strip()
        
        writer.writerow(out_row)

print(f"Mapped CSV created successfully at {output_file}.")
