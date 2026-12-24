// Hạ tầng riêng của MỘT khách: mạng, IP, máy ảo web và MySQL Flexible Server trong mạng riêng.
// Web quản trị triển khai tệp này vào rg-songka-khach. Biên dịch: az bicep build -f infra/khach.bicep
param ma string
param ten string
param khuVuc string
param kichThuocVm string
param mucDb string
param bacDb string
param dungLuongGb int
param khoaSsh string
param danhTinhId string
// Đổi số này thì script cài đặt chạy lại
param lanChay int
@secure()
param matKhauDb string
@secure()
param kichBan string

var the = { ungdung: 'songka', khach: ma }

resource nsg 'Microsoft.Network/networkSecurityGroups@2024-05-01' = {
  name: 'nsg-${ma}'
  location: khuVuc
  tags: the
  properties: {
    // Chỉ mở web. Không mở SSH: quản trị máy qua Azure Run Command
    securityRules: [
      {
        name: 'web'
        properties: {
          priority: 100
          direction: 'Inbound'
          access: 'Allow'
          protocol: 'Tcp'
          sourceAddressPrefix: 'Internet'
          sourcePortRange: '*'
          destinationAddressPrefix: '*'
          destinationPortRanges: ['80', '443']
        }
      }
    ]
  }
}

resource vnet 'Microsoft.Network/virtualNetworks@2024-05-01' = {
  name: 'vnet-${ma}'
  location: khuVuc
  tags: the
  properties: {
    addressSpace: { addressPrefixes: ['10.10.0.0/16'] }
    subnets: [
      {
        name: 'web'
        properties: { addressPrefix: '10.10.1.0/24', networkSecurityGroup: { id: nsg.id } }
      }
      {
        name: 'db'
        properties: {
          addressPrefix: '10.10.2.0/24'
          delegations: [{ name: 'mysql', properties: { serviceName: 'Microsoft.DBforMySQL/flexibleServers' } }]
        }
      }
    ]
  }
}

resource dns 'Microsoft.Network/privateDnsZones@2020-06-01' = {
  name: '${ten}.private.mysql.database.azure.com'
  location: 'global'
  tags: the
}

resource dnsLink 'Microsoft.Network/privateDnsZones/virtualNetworkLinks@2020-06-01' = {
  parent: dns
  name: 'vnet-${ma}'
  location: 'global'
  properties: { registrationEnabled: false, virtualNetwork: { id: vnet.id } }
}

resource mysql 'Microsoft.DBforMySQL/flexibleServers@2024-12-30' = {
  name: ten
  location: khuVuc
  tags: the
  sku: { name: mucDb, tier: bacDb }
  properties: {
    createMode: 'Default'
    version: '8.4'
    administratorLogin: 'songkaadmin'
    administratorLoginPassword: matKhauDb
    // Tự tăng dung lượng tắt: tăng là nâng gói, phải trả tiền trước
    storage: { storageSizeGB: dungLuongGb, autoGrow: 'Disabled', autoIoScaling: 'Disabled' }
    backup: { backupRetentionDays: 7, geoRedundantBackup: 'Disabled' }
    highAvailability: { mode: 'Disabled' }
    network: {
      delegatedSubnetResourceId: '${vnet.id}/subnets/db'
      privateDnsZoneResourceId: dns.id
      publicNetworkAccess: 'Disabled'
    }
  }
  dependsOn: [dnsLink]
}

resource csdl 'Microsoft.DBforMySQL/flexibleServers/databases@2024-12-30' = {
  parent: mysql
  name: 'songka'
  properties: { charset: 'utf8mb4', collation: 'utf8mb4_unicode_ci' }
}

resource ip 'Microsoft.Network/publicIPAddresses@2024-05-01' = {
  name: 'ip-${ma}'
  location: khuVuc
  tags: the
  sku: { name: 'Standard' }
  properties: { publicIPAllocationMethod: 'Static', dnsSettings: { domainNameLabel: ten } }
}

resource nic 'Microsoft.Network/networkInterfaces@2024-05-01' = {
  name: 'nic-${ma}'
  location: khuVuc
  tags: the
  properties: {
    ipConfigurations: [
      {
        name: 'ip'
        properties: {
          subnet: { id: '${vnet.id}/subnets/web' }
          publicIPAddress: { id: ip.id }
          privateIPAllocationMethod: 'Dynamic'
        }
      }
    ]
  }
}

resource vm 'Microsoft.Compute/virtualMachines@2024-07-01' = {
  name: 'vm-${ma}'
  location: khuVuc
  tags: the
  // Danh tính chung chỉ có quyền đọc gói phát hành
  identity: { type: 'UserAssigned', userAssignedIdentities: { '${danhTinhId}': {} } }
  properties: {
    hardwareProfile: { vmSize: kichThuocVm }
    storageProfile: {
      imageReference: { publisher: 'Canonical', offer: 'ubuntu-24_04-lts', sku: 'server', version: 'latest' }
      osDisk: { name: 'dia-${ma}', createOption: 'FromImage', diskSizeGB: 32, managedDisk: { storageAccountType: 'StandardSSD_LRS' } }
    }
    osProfile: {
      computerName: 'vm-${ma}'
      adminUsername: 'songka'
      linuxConfiguration: {
        disablePasswordAuthentication: true
        ssh: { publicKeys: [{ path: '/home/songka/.ssh/authorized_keys', keyData: khoaSsh }] }
      }
    }
    networkProfile: { networkInterfaces: [{ id: nic.id }] }
  }
}

resource caiDat 'Microsoft.Compute/virtualMachines/extensions@2024-07-01' = {
  parent: vm
  name: 'caidat'
  location: khuVuc
  properties: {
    publisher: 'Microsoft.Azure.Extensions'
    type: 'CustomScript'
    typeHandlerVersion: '2.1'
    autoUpgradeMinorVersion: true
    settings: { timestamp: lanChay }
    protectedSettings: { script: kichBan }
  }
  dependsOn: [csdl]
}
